<?php

use App\Health\AvailabilityCheckRunner;
use App\Health\CertificateCheckRunner;
use App\Jobs\RunAvailabilityCheck;
use App\Jobs\RunCertificateCheck;
use App\Models\AvailabilityCheck;
use App\Models\CertificateCheck;
use App\Models\Finding;
use App\Models\PublicScanSession;
use App\Models\Scan;
use App\Models\Target;
use App\Models\TargetPage;
use App\Models\User;
use App\Network\DnsResolver;
use App\Network\HttpsEndpoint;
use App\Network\HttpsFetcher;
use App\Network\TlsCertificateInspector;
use App\Scanning\PublicDatasetBootstrapper;
use App\Scanning\Reservation\RequestMutex;
use App\Scanning\Reservation\ReservationGate;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Sleep;

afterEach(function (): void {
    if (DB::getDefaultConnection() === 'health_b03_b04_test') {
        DB::disconnect('health_b03_b04_test');
        DB::setDefaultConnection('sqlite');
        DB::purge('health_b03_b04_test');
    }
});

function bootIsolatedHealthPublicDb(): User
{
    config()->set([
        'scanning.dataset' => 'public',
        'scanning.reservations_enabled' => true,
        'public-network.enabled' => true,
        'public-network.transport_verified' => false,
        'public-network.approval' => [
            'allowed_domains' => ['gresikkab.go.id'],
            'reference' => 'Persetujuan cakupan subdomain gresikkab.go.id oleh Mas Aris',
            'method' => 'GET',
            'path' => '/',
            'port' => 443,
            'delay_seconds' => 2,
            'concurrency' => 1,
            'max_requests' => 2,
            'redirects' => false,
            'private_evidence' => true,
            'max_session_minutes' => 120,
        ],
        'database.connections.health_b03_b04_test' => [
            'driver' => 'sqlite',
            'url' => '',
            'database' => ':memory:',
            'prefix' => '',
            'foreign_key_constraints' => true,
        ],
    ]);

    DB::purge('health_b03_b04_test');
    DB::setDefaultConnection('health_b03_b04_test');
    app(PublicDatasetBootstrapper::class)->initializeInMemoryForTesting('health_b03_b04_test');
    Artisan::call('migrate', [
        '--database' => 'health_b03_b04_test',
        '--force' => true,
        '--no-interaction' => true,
    ]);

    app()->instance(ReservationGate::class, new ReservationGate(1, 1, 0));
    app()->instance(RequestMutex::class, new class(sys_get_temp_dir().'/b03_b04_test_mutex', 2) extends RequestMutex
    {
        public function run(Closure $request): mixed
        {
            return $request();
        }
    });

    return User::factory()->create();
}

test('B03 availability workflow checks exact registered URL, stops on 403/429/5xx, confirms unreachable on 2/2 timeouts, and keeps findings/scans isolated', function () {
    Sleep::fake();
    Queue::fake();
    $user = bootIsolatedHealthPublicDb();

    $dns = new class implements DnsResolver
    {
        public int $calls = 0;

        public bool $fail = false;

        public function resolve(string $host): array
        {
            $this->calls++;
            if ($this->fail) {
                throw new DomainException('Resolusi DNS gagal.');
            }

            return ['172.67.75.136'];
        }
    };

    $http = new class implements HttpsFetcher
    {
        /** @var list<array{status: int|null, error: string|null, location: string|null}> */
        public array $script = [];

        /** @var list<string> */
        public array $urls = [];

        public function fetch(HttpsEndpoint $endpoint, string $identity): array
        {
            $this->urls[] = $endpoint->url();
            $next = array_shift($this->script) ?? ['status' => 200, 'error' => null, 'location' => null];

            return [
                'status' => $next['status'],
                'body' => '',
                'truncated' => false,
                'error' => $next['error'],
                'user_agent' => 'test-ua',
                'location' => $next['location'],
                'content_type' => 'text/html; charset=utf-8',
            ];
        }
    };

    app()->instance(DnsResolver::class, $dns);
    app()->instance(HttpsFetcher::class, $http);

    $target = Target::factory()->create([
        'host' => 'mpp.gresikkab.go.id',
        'path' => '/layanan',
        'is_active' => true,
        'scope_notes' => 'Scope Gresik',
    ]);
    TargetPage::query()->create(['target_id' => $target->id, 'path' => '/kontak']);

    $this->actingAs($user)
        ->post(route('public-scan-sessions.store'), ['duration_minutes' => 60, 'risk_accepted' => '1'])
        ->assertRedirect();

    // Unregistered path rejected
    $this->actingAs($user)
        ->post(route('targets.checks.availability', $target), ['path' => '/tidak-terdaftar'])
        ->assertSessionHasErrors('availability');
    expect(AvailabilityCheck::count())->toBe(0);

    // 1. HTTP 200 on exact /kontak -> 1 attempt, responding, 0 scans/findings touched
    $http->script = [['status' => 200, 'error' => null, 'location' => null]];
    $this->actingAs($user)
        ->post(route('targets.checks.availability', $target), ['path' => '/kontak'])
        ->assertRedirect(route('targets.show', $target));

    $check1 = AvailabilityCheck::query()->latest('id')->firstOrFail();
    Queue::assertPushedOn('scans', RunAvailabilityCheck::class, fn (RunAvailabilityCheck $job): bool => $job->checkId === $check1->id);

    // Double-click while queued rejected
    $this->actingAs($user)
        ->post(route('targets.checks.availability', $target), ['path' => '/kontak'])
        ->assertSessionHasErrors('availability');

    (new RunAvailabilityCheck($check1->id))->handle(app(AvailabilityCheckRunner::class));
    $check1->refresh();
    expect($check1->status)->toBe('completed')
        ->and($check1->target_url)->toBe('https://mpp.gresikkab.go.id/kontak')
        ->and($check1->classification)->toBe('responding')
        ->and($check1->attempt_count)->toBe(1)
        ->and($check1->recheck_performed)->toBeFalse()
        ->and($http->urls)->toBe(['https://mpp.gresikkab.go.id/kontak'])
        ->and(Scan::count())->toBe(0)
        ->and(Finding::count())->toBe(0);

    // 2. HTTP 429 -> stops immediately (1 attempt, responding_with_error, NO recheck)
    $http->urls = [];
    $http->script = [['status' => 429, 'error' => null, 'location' => null]];
    $this->actingAs($user)
        ->post(route('targets.checks.availability', $target), ['path' => '/layanan'])
        ->assertRedirect();
    $check429 = AvailabilityCheck::query()->latest('id')->firstOrFail();
    (new RunAvailabilityCheck($check429->id))->handle(app(AvailabilityCheckRunner::class));
    expect($check429->fresh()->classification)->toBe('responding_with_error')
        ->and($check429->fresh()->http_status)->toBe(429)
        ->and($check429->fresh()->attempt_count)->toBe(1)
        ->and($http->urls)->toHaveCount(1);

    // 3. HTTP 503 -> 1 attempt, responding_with_error (NOT unreachable/down)
    $http->urls = [];
    $http->script = [['status' => 503, 'error' => null, 'location' => null]];
    $this->actingAs($user)
        ->post(route('targets.checks.availability', $target), ['path' => '/layanan'])
        ->assertRedirect();
    $check503 = AvailabilityCheck::query()->latest('id')->firstOrFail();
    (new RunAvailabilityCheck($check503->id))->handle(app(AvailabilityCheckRunner::class));
    expect($check503->fresh()->classification)->toBe('responding_with_error')
        ->and($check503->fresh()->http_status)->toBe(503)
        ->and($check503->fresh()->attempt_count)->toBe(1)
        ->and($check503->fresh()->threshold_reached)->toBeFalse();

    // 4. Two consecutive timeouts -> bounded confirmation recheck (2/2), unreachable_from_probe + in-app notice
    $http->urls = [];
    $http->script = [
        ['status' => null, 'error' => 'curl_28', 'location' => null],
        ['status' => null, 'error' => 'curl_28', 'location' => null],
    ];
    $this->actingAs($user)
        ->post(route('targets.checks.availability', $target), ['path' => '/layanan'])
        ->assertRedirect();
    $checkTimeout = AvailabilityCheck::query()->latest('id')->firstOrFail();
    (new RunAvailabilityCheck($checkTimeout->id))->handle(app(AvailabilityCheckRunner::class));
    $checkTimeout->refresh();
    expect($checkTimeout->classification)->toBe('unreachable_from_probe')
        ->and($checkTimeout->attempt_count)->toBe(2)
        ->and($checkTimeout->recheck_performed)->toBeTrue()
        ->and($checkTimeout->threshold_reached)->toBeTrue()
        ->and($checkTimeout->in_app_notice)->not->toBeNull();

    // Detail page renders B03 history + in-app notice distinctly from judol findings
    $this->actingAs($user)
        ->get(route('targets.show', $target))
        ->assertOk()
        ->assertSee('Ketersediaan Akses')
        ->assertSee('Tidak dapat diakses dari titik pemeriksaan')
        ->assertSee('https://mpp.gresikkab.go.id/kontak');

    // 5. Session revoked while queued -> cancels with 0 DNS/HTTP
    $dns->calls = 0;
    $http->urls = [];
    $this->actingAs($user)
        ->post(route('targets.checks.availability', $target), ['path' => '/layanan'])
        ->assertRedirect();
    $checkRevoked = AvailabilityCheck::query()->latest('id')->firstOrFail();
    $session = PublicScanSession::query()->firstOrFail();
    $this->actingAs($user)->post(route('public-scan-sessions.revoke', $session))->assertRedirect();

    (new RunAvailabilityCheck($checkRevoked->id))->handle(app(AvailabilityCheckRunner::class));
    expect($checkRevoked->fresh()->status)->toBe('cancelled')
        ->and($checkRevoked->fresh()->classification)->toBe('inconclusive')
        ->and($dns->calls)->toBe(0)
        ->and($http->urls)->toBe([]);
});

test('B04 certificate workflow runs at hostname level, stores separate TLS observations, and respects gates and fixture isolation', function () {
    Sleep::fake();
    Queue::fake();
    $user = bootIsolatedHealthPublicDb();

    $dns = new class implements DnsResolver
    {
        public int $calls = 0;

        public function resolve(string $host): array
        {
            $this->calls++;

            return ['172.67.75.136'];
        }
    };

    $inspector = new class implements TlsCertificateInspector
    {
        public int $calls = 0;

        /** @var array<string, mixed> */
        public array $next = [];

        public function inspect(HttpsEndpoint $endpoint): array
        {
            $this->calls++;

            return $this->next;
        }
    };

    app()->instance(DnsResolver::class, $dns);
    app()->instance(TlsCertificateInspector::class, $inspector);

    $target = Target::factory()->create([
        'host' => 'jdih.gresikkab.go.id',
        'path' => '/beranda',
        'is_active' => true,
        'scope_notes' => 'Scope Gresik',
    ]);
    TargetPage::query()->create(['target_id' => $target->id, 'path' => '/peraturan']);

    $this->actingAs($user)
        ->post(route('public-scan-sessions.store'), ['duration_minutes' => 60, 'risk_accepted' => '1'])
        ->assertRedirect();

    $inspector->next = [
        'handshake_ok' => true,
        'checked_at' => now()->utc(),
        'valid_from' => now()->utc()->subDays(20),
        'valid_to' => now()->utc()->addDays(12),
        'days_remaining' => 12,
        'hostname_matches' => true,
        'chain_valid' => true,
        'issuer_cn' => 'Let\'s Encrypt Synthetic CA',
        'subject_cn' => 'jdih.gresikkab.go.id',
        'san_entries' => ['jdih.gresikkab.go.id'],
        'failure_code' => null,
    ];

    $this->actingAs($user)
        ->post(route('targets.checks.certificate', $target))
        ->assertRedirect(route('targets.show', $target));

    $certCheck = CertificateCheck::query()->firstOrFail();
    Queue::assertPushedOn('scans', RunCertificateCheck::class, fn (RunCertificateCheck $job): bool => $job->checkId === $certCheck->id);

    // Double-click rejected
    $this->actingAs($user)
        ->post(route('targets.checks.certificate', $target))
        ->assertSessionHasErrors('certificate');

    (new RunCertificateCheck($certCheck->id))->handle(app(CertificateCheckRunner::class));
    $certCheck->refresh();

    expect($certCheck->status)->toBe('completed')
        ->and($certCheck->host_snapshot)->toBe('jdih.gresikkab.go.id')
        ->and($certCheck->classification)->toBe('expiring_soon')
        ->and($certCheck->days_remaining)->toBe(12)
        ->and($certCheck->hostname_matches)->toBeTrue()
        ->and($certCheck->chain_valid)->toBeTrue()
        ->and($inspector->calls)->toBe(1)
        ->and(Scan::count())->toBe(0)
        ->and(Finding::count())->toBe(0);

    $this->actingAs($user)
        ->get(route('targets.show', $target))
        ->assertOk()
        ->assertSee('Sertifikat SSL/TLS')
        ->assertSee('Mendekati kedaluwarsa')
        ->assertSee('12 hari');

    // Session revoked while queued -> cancels before DNS/TLS
    $dns->calls = 0;
    $inspector->calls = 0;
    $this->actingAs($user)
        ->post(route('targets.checks.certificate', $target))
        ->assertRedirect();
    $queued = CertificateCheck::query()->latest('id')->firstOrFail();
    $session = PublicScanSession::query()->firstOrFail();
    $this->actingAs($user)->post(route('public-scan-sessions.revoke', $session))->assertRedirect();

    (new RunCertificateCheck($queued->id))->handle(app(CertificateCheckRunner::class));
    expect($queued->fresh()->status)->toBe('cancelled')
        ->and($queued->fresh()->classification)->toBe('inconclusive')
        ->and($dns->calls)->toBe(0)
        ->and($inspector->calls)->toBe(0);
});

test('B03 and B04 endpoints enforce auth, CSRF, and stay blocked on fixture dataset', function () {
    $user = User::factory()->create();
    $target = Target::factory()->create([
        'host' => 'poedak.gresikkab.go.id',
        'path' => '/',
        'is_active' => true,
        'scope_notes' => 'Fixture demo',
    ]);

    // Guest redirected
    $this->post(route('targets.checks.availability', $target))->assertRedirect(route('login'));
    $this->post(route('targets.checks.certificate', $target))->assertRedirect(route('login'));

    // Fixture dataset blocks both endpoints & shows clear reason without active public buttons
    $this->actingAs($user)
        ->get(route('targets.show', $target))
        ->assertOk()
        ->assertDontSee('>Cek ketersediaan</button>', false)
        ->assertDontSee('>Cek sertifikat TLS</button>', false);

    $this->actingAs($user)
        ->post(route('targets.checks.availability', $target), ['path' => '/'])
        ->assertSessionHasErrors('availability');

    $this->actingAs($user)
        ->post(route('targets.checks.certificate', $target))
        ->assertSessionHasErrors('certificate');

    expect(AvailabilityCheck::count())->toBe(0)
        ->and(CertificateCheck::count())->toBe(0);

    // CSRF enforced
    $this->app->bind(PreventRequestForgery::class, fn ($app) => new class($app, $app['encrypter']) extends PreventRequestForgery
    {
        protected function runningUnitTests()
        {
            return false;
        }
    });
    $this->actingAs($user)->post(route('targets.checks.availability', $target))->assertStatus(419);
    $this->actingAs($user)->post(route('targets.checks.certificate', $target))->assertStatus(419);
});

test('B03 and B04 handle HTTP 403, DNS failure, expired session between attempts, and un-migrated schema safely', function () {
    Sleep::fake();
    Queue::fake();
    $user = bootIsolatedHealthPublicDb();

    $dns = new class implements DnsResolver
    {
        public int $calls = 0;

        public bool $fail = false;

        public function resolve(string $host): array
        {
            $this->calls++;
            if ($this->fail) {
                throw new DomainException('Resolusi DNS gagal.');
            }

            return ['172.67.75.136'];
        }
    };

    $http = new class implements HttpsFetcher
    {
        /** @var list<array{status: int|null, error: string|null, location: string|null, expireSessionAfter?: bool}> */
        public array $script = [];

        public int $calls = 0;

        public function fetch(HttpsEndpoint $endpoint, string $identity): array
        {
            $this->calls++;
            $next = array_shift($this->script) ?? ['status' => 200, 'error' => null, 'location' => null];
            if (($next['expireSessionAfter'] ?? false) === true) {
                PublicScanSession::query()->update(['ends_at' => now()->utc()->subMinute()]);
            }

            return [
                'status' => $next['status'],
                'body' => '',
                'truncated' => false,
                'error' => $next['error'],
                'user_agent' => 'test-ua',
                'location' => $next['location'],
                'content_type' => 'text/html',
            ];
        }
    };

    app()->instance(DnsResolver::class, $dns);
    app()->instance(HttpsFetcher::class, $http);

    $target = Target::factory()->create([
        'host' => 'spbe.gresikkab.go.id',
        'path' => '/',
        'is_active' => true,
        'scope_notes' => 'Scope Gresik',
    ]);

    $this->actingAs($user)
        ->post(route('public-scan-sessions.store'), ['duration_minutes' => 60, 'risk_accepted' => '1'])
        ->assertRedirect();

    // 1. HTTP 403 -> stop immediately (1 attempt, responding_with_error)
    $http->script = [['status' => 403, 'error' => null, 'location' => null]];
    $this->actingAs($user)->post(route('targets.checks.availability', $target), ['path' => '/'])->assertRedirect();
    $check403 = AvailabilityCheck::query()->latest('id')->firstOrFail();
    (new RunAvailabilityCheck($check403->id))->handle(app(AvailabilityCheckRunner::class));
    expect($check403->fresh()->classification)->toBe('responding_with_error')
        ->and($check403->fresh()->http_status)->toBe(403)
        ->and($check403->fresh()->attempt_count)->toBe(1)
        ->and($http->calls)->toBe(1);

    // 2. DNS failure on B03 (2/2) -> unreachable_from_probe; DNS failure on B04 -> inconclusive (NOT invalid)
    $dns->fail = true;
    $this->actingAs($user)->post(route('targets.checks.availability', $target), ['path' => '/'])->assertRedirect();
    $checkDns = AvailabilityCheck::query()->latest('id')->firstOrFail();
    (new RunAvailabilityCheck($checkDns->id))->handle(app(AvailabilityCheckRunner::class));
    expect($checkDns->fresh()->classification)->toBe('unreachable_from_probe')
        ->and($checkDns->fresh()->attempt_count)->toBe(2)
        ->and($checkDns->fresh()->threshold_reached)->toBeTrue();

    $this->actingAs($user)->post(route('targets.checks.certificate', $target))->assertRedirect();
    $certDns = CertificateCheck::query()->latest('id')->firstOrFail();
    (new RunCertificateCheck($certDns->id))->handle(app(CertificateCheckRunner::class));
    expect($certDns->fresh()->classification)->toBe('inconclusive')
        ->and($certDns->fresh()->failure_code)->toBe('dns_or_connect_error');

    // 3. Session expires AFTER attempt #1 timeout -> stops before attempt #2, records inconclusive (NOT down)
    $dns->fail = false;
    $http->calls = 0;
    $http->script = [
        ['status' => null, 'error' => 'curl_28', 'location' => null, 'expireSessionAfter' => true],
        ['status' => null, 'error' => 'curl_28', 'location' => null],
    ];
    $this->actingAs($user)->post(route('targets.checks.availability', $target), ['path' => '/'])->assertRedirect();
    $checkSingleTimeout = AvailabilityCheck::query()->latest('id')->firstOrFail();
    (new RunAvailabilityCheck($checkSingleTimeout->id))->handle(app(AvailabilityCheckRunner::class));
    expect($checkSingleTimeout->fresh()->classification)->toBe('inconclusive')
        ->and($checkSingleTimeout->fresh()->attempt_count)->toBe(1)
        ->and($checkSingleTimeout->fresh()->threshold_reached)->toBeFalse()
        ->and($http->calls)->toBe(1);

    // 4. Target detail stays safe (HTTP 200) if B03/B04 tables are not migrated yet on an active DB
    Schema::drop('availability_checks');
    Schema::drop('certificate_checks');

    $this->actingAs($user)
        ->get(route('targets.show', $target))
        ->assertOk()
        ->assertSee('Skema tabel pemeriksaan ketersediaan akses dan sertifikat SSL/TLS belum dimigrasikan pada database aktif ini.');
});
