<?php

use App\Health\AvailabilityCheckRunner;
use App\Health\CertificateCheckRunner;
use App\Jobs\RunAvailabilityCheck;
use App\Jobs\RunCertificateCheck;
use App\Jobs\RunPublicScan;
use App\Models\AvailabilityCheck;
use App\Models\CertificateCheck;
use App\Models\PublicScanSession;
use App\Models\PublicScheduleSetting;
use App\Models\Scan;
use App\Models\Target;
use App\Models\TargetPage;
use App\Models\User;
use App\Network\DnsResolver;
use App\Network\HttpsEndpoint;
use App\Network\HttpsFetcher;
use App\Network\PinnedHttpsTransport;
use App\Network\PinnedTlsCertificateInspector;
use App\Network\SystemDnsResolver;
use App\Network\TlsCertificateInspector;
use App\Network\TriggerAwareDnsResolver;
use App\Scanning\PublicDatasetBootstrapper;
use App\Scanning\PublicPilotGate;
use App\Scanning\PublicScanRunner;
use App\Scanning\Reservation\RequestMutex;
use App\Scanning\Reservation\ReservationGate;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Sleep;

afterEach(function (): void {
    CarbonImmutable::setTestNow();
    if (DB::getDefaultConnection() === 'strict_trigger_test') {
        DB::disconnect('strict_trigger_test');
        DB::setDefaultConnection('sqlite');
        DB::purge('strict_trigger_test');
    }
});

function bootIsolatedStrictTriggerDb(): User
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
            'scheduled_daily' => [
                'allowed' => true,
                'reference' => 'Persetujuan jadwal harian tanpa operator untuk *.gresikkab.go.id',
                'max_days' => 30,
                'max_targets_per_run' => 25,
                'max_pages_per_run' => 100,
            ],
        ],
        'database.connections.strict_trigger_test' => [
            'driver' => 'sqlite',
            'url' => '',
            'database' => ':memory:',
            'prefix' => '',
            'foreign_key_constraints' => true,
        ],
    ]);

    DB::purge('strict_trigger_test');
    DB::setDefaultConnection('strict_trigger_test');
    app(PublicDatasetBootstrapper::class)->initializeInMemoryForTesting('strict_trigger_test');
    Artisan::call('migrate', [
        '--database' => 'strict_trigger_test',
        '--force' => true,
        '--no-interaction' => true,
    ]);

    app()->instance(ReservationGate::class, new ReservationGate(1, 1, 0));
    app()->instance(RequestMutex::class, new class(sys_get_temp_dir().'/strict_trigger_test_mutex', 2) extends RequestMutex
    {
        public function run(Closure $request): mixed
        {
            return $request();
        }
    });

    return User::factory()->create();
}

test('one-step manual scan activates session and immediately queues exact single page or all pages with updated honest consent text', function () {
    Queue::fake();
    $user = bootIsolatedStrictTriggerDb();

    $target = Target::factory()->create([
        'host' => 'mpp.gresikkab.go.id',
        'path' => '/layanan',
        'is_active' => true,
        'scope_notes' => 'Scope Gresik',
    ]);
    TargetPage::query()->create(['target_id' => $target->id, 'path' => '/kontak']);

    // Even before manual session is active, Target Detail shows one-step Scan buttons & modal dialog with honest non-"GET /" text
    $this->actingAs($user)
        ->get(route('targets.show', $target))
        ->assertOk()
        ->assertSee('public-scan-session-dialog')
        ->assertSee('Scan halaman ini')
        ->assertSee('Scan semua halaman terdaftar')
        ->assertSee('Scan Terpadu')
        ->assertDontSee('HTTPS:443 GET /');

    // Missing risk acknowledgement rejects without creating session or scan
    $this->actingAs($user)
        ->post(route('targets.scans.public', $target), [
            'path' => '/layanan',
            'activate_session' => '1',
            'duration_minutes' => 60,
        ])
        ->assertSessionHasErrors('risk_accepted');
    expect(PublicScanSession::count())->toBe(0)
        ->and(Scan::count())->toBe(0);

    // Unregistered path rejects BEFORE creating session
    $this->actingAs($user)
        ->post(route('targets.scans.public', $target), [
            'path' => '/tidak-terdaftar',
            'activate_session' => '1',
            'duration_minutes' => 60,
            'risk_accepted' => '1',
        ])
        ->assertSessionHasErrors('scan');
    expect(PublicScanSession::count())->toBe(0)
        ->and(Scan::count())->toBe(0);

    // One-step single page: creates session AND immediately queues exact /layanan scan + B03 + B04
    $this->actingAs($user)
        ->post(route('targets.scans.public', $target), [
            'path' => '/layanan',
            'activate_session' => '1',
            'duration_minutes' => 60,
            'risk_accepted' => '1',
        ])
        ->assertRedirect(route('targets.show', $target));

    $session = PublicScanSession::query()->firstOrFail();
    $scan = Scan::query()->firstOrFail();
    expect($session->risk_acknowledgement_text)->toContain('Scan Terpadu')
        ->and($session->risk_acknowledgement_text)->not->toContain('GET / terbatas')
        ->and($scan->target_path)->toBe('/layanan')
        ->and($scan->trigger)->toBe('manual')
        ->and(AvailabilityCheck::where('scan_id', $scan->id)->count())->toBe(1)
        ->and(CertificateCheck::count())->toBe(1);

    // Revoke session, then test one-step "Scan semua halaman terdaftar" when /layanan is ALREADY queued:
    // creates session and queues the remaining idle page (/kontak) without duplicating /layanan
    $session->update(['revoked_at' => now()->utc()]);
    $this->actingAs($user)
        ->post(route('targets.scans.public-all', $target), [
            'activate_session' => '1',
            'duration_minutes' => 30,
            'risk_accepted' => '1',
        ])
        ->assertRedirect(route('targets.show', $target));

    expect(PublicScanSession::count())->toBe(2)
        ->and(Scan::count())->toBe(2)
        ->and(Scan::where('target_path', '/kontak')->count())->toBe(1)
        ->and(CertificateCheck::count())->toBe(1);

    // Revoke session again when ALL pages are already queued: session activates, scan fails with clear message (no duplicate jobs)
    PublicScanSession::query()->update(['revoked_at' => now()->utc()]);
    $this->actingAs($user)
        ->post(route('targets.scans.public-all', $target), [
            'activate_session' => '1',
            'duration_minutes' => 30,
            'risk_accepted' => '1',
        ])
        ->assertSessionHasErrors('scan');

    expect(PublicScanSession::activeLatest())->not->toBeNull()
        ->and(Scan::count())->toBe(2);

    // Revoking session via UI immediately cancels still-queued manual scans/B03/B04 so UI unlocks without waiting for a worker
    $activeSession = PublicScanSession::activeLatest();
    expect($activeSession)->not->toBeNull();
    $this->actingAs($user)
        ->post(route('public-scan-sessions.revoke', $activeSession))
        ->assertRedirect();

    expect(Scan::whereIn('status', ['queued', 'running'])->count())->toBe(0)
        ->and(AvailabilityCheck::whereIn('status', ['queued', 'running'])->count())->toBe(0)
        ->and(CertificateCheck::whereIn('status', ['queued', 'running'])->count())->toBe(0);

    $this->actingAs($user)
        ->get(route('targets.show', $target))
        ->assertOk()
        ->assertDontSee('Sedang antre / berjalan')
        ->assertSee('Scan halaman ini')
        ->assertSee('Scan semua halaman terdaftar (2 halaman)');

    // CSRF enforced on one-step POST
    $this->app->bind(PreventRequestForgery::class, fn ($app) => new class($app, $app['encrypter']) extends PreventRequestForgery
    {
        protected function runningUnitTests()
        {
            return false;
        }
    });
    $this->actingAs($user)->post(route('targets.scans.public', $target), ['activate_session' => '1'])->assertStatus(419);
    $this->actingAs($user)->post(route('targets.scans.public-all', $target), ['activate_session' => '1'])->assertStatus(419);
});

test('enabling Jadwal Otomatis never creates or extends a manual session', function () {
    $user = bootIsolatedStrictTriggerDb();

    $this->actingAs($user)
        ->put(route('public-schedule.update'), [
            'version' => 0,
            'is_enabled' => '1',
            'run_time_wib' => '03:00',
            'authorized_until_date' => now()->timezone('Asia/Jakarta')->addDays(7)->format('Y-m-d'),
            'unattended_risk_accepted' => '1',
        ])
        ->assertRedirect(route('public-schedule.show'));

    expect(PublicScheduleSetting::activeAuthorized())->not->toBeNull()
        ->and(PublicScanSession::count())->toBe(0);
});

test('strict trigger-bound I/O gate rejects manual jobs when manual session expired even if scheduled auth is active', function () {
    Sleep::fake();
    $user = bootIsolatedStrictTriggerDb();

    // Scheduled auth ACTIVE, manual session EXPIRED
    PublicScheduleSetting::query()->create([
        'id' => 1,
        'is_enabled' => true,
        'run_time_wib' => '03:00',
        'authorized_until' => now()->utc()->addDays(5),
        'unattended_risk_accepted' => true,
        'unattended_risk_text' => 'Izin jadwal aktif',
        'approval_reference' => 'Ref',
        'version' => 1,
    ]);
    PublicScanSession::query()->create([
        'user_id' => $user->id,
        'actor_identifier' => 'operator:1',
        'scope_domains' => ['gresikkab.go.id'],
        'approval_reference' => 'Ref',
        'risk_accepted' => true,
        'risk_acknowledgement_text' => 'Expired',
        'starts_at' => now()->utc()->subHours(2),
        'ends_at' => now()->utc()->subMinute(),
    ]);

    // Low-level I/O pre-socket authorization MUST reject trigger='manual' (NO fallback to scheduled auth!)
    $gate = app(PublicPilotGate::class);
    $manualEndpoint = HttpsEndpoint::publicHost('poedak.gresikkab.go.id', '172.67.75.136', '/', 'manual');
    expect($manualEndpoint->trigger)->toBe('manual');
    expect(fn () => $gate->assertTransportAuthorizedForTrigger('manual', 'poedak.gresikkab.go.id', '/'))
        ->toThrow(DomainException::class);
    expect(fn () => (new PinnedHttpsTransport)->assertEndpointAuthorized($manualEndpoint))
        ->toThrow(DomainException::class);
    expect(fn () => (new PinnedTlsCertificateInspector)->assertEndpointAuthorized($manualEndpoint))
        ->toThrow(DomainException::class);

    // Queued manual scan, B03, and B04 jobs ALL cancel with 0 DNS/HTTP/TLS
    $dns = new class implements DnsResolver
    {
        public int $calls = 0;

        public function resolve(string $host): array
        {
            $this->calls++;

            return ['172.67.75.136'];
        }
    };
    $http = new class implements HttpsFetcher
    {
        public int $calls = 0;

        public function fetch(HttpsEndpoint $endpoint, string $identity): array
        {
            $this->calls++;

            return ['status' => 200, 'body' => '', 'truncated' => false, 'error' => null, 'user_agent' => 'ua', 'location' => null, 'content_type' => 'text/html'];
        }
    };
    $tls = new class implements TlsCertificateInspector
    {
        public int $calls = 0;

        public function inspect(HttpsEndpoint $endpoint): array
        {
            $this->calls++;

            return ['handshake_ok' => true, 'checked_at' => now()->utc(), 'valid_from' => null, 'valid_to' => null, 'days_remaining' => 60, 'hostname_matches' => true, 'chain_valid' => true, 'issuer_cn' => null, 'subject_cn' => null, 'san_entries' => [], 'failure_code' => null];
        }
    };
    app()->instance(DnsResolver::class, $dns);
    app()->instance(HttpsFetcher::class, $http);
    app()->instance(TlsCertificateInspector::class, $tls);

    $target = Target::factory()->create(['host' => 'poedak.gresikkab.go.id', 'path' => '/', 'is_active' => true, 'scope_notes' => 'Scope']);
    $scan = Scan::query()->create(['target_id' => $target->id, 'target_path' => '/', 'trigger' => 'manual', 'status' => 'queued', 'checker_version' => 'public-transport-1.0.0', 'configuration' => ['mode' => 'public', 'target_path' => '/']]);
    $avail = AvailabilityCheck::query()->create(['target_id' => $target->id, 'target_path' => '/', 'target_url' => 'https://poedak.gresikkab.go.id/', 'trigger' => 'manual', 'status' => 'queued']);
    $cert = CertificateCheck::query()->create(['target_id' => $target->id, 'host_snapshot' => $target->host, 'trigger' => 'manual', 'status' => 'queued']);

    (new RunPublicScan($scan->id))->handle(app(PublicScanRunner::class));
    (new RunAvailabilityCheck($avail->id))->handle(app(AvailabilityCheckRunner::class));
    (new RunCertificateCheck($cert->id))->handle(app(CertificateCheckRunner::class));

    expect($scan->fresh()->status)->toBe('cancelled')
        ->and($avail->fresh()->status)->toBe('cancelled')
        ->and($cert->fresh()->status)->toBe('cancelled')
        ->and($dns->calls)->toBe(0)
        ->and($http->calls)->toBe(0)
        ->and($tls->calls)->toBe(0);
});

test('strict trigger-bound I/O gate rejects scheduled jobs when schedule is disabled even if manual session is active', function () {
    Sleep::fake();
    $user = bootIsolatedStrictTriggerDb();

    // Manual 120-min session ACTIVE, Scheduled auth DISABLED
    PublicScanSession::query()->create([
        'user_id' => $user->id,
        'actor_identifier' => 'operator:1',
        'scope_domains' => ['gresikkab.go.id'],
        'approval_reference' => 'Ref',
        'risk_accepted' => true,
        'risk_acknowledgement_text' => 'Active manual session',
        'starts_at' => now()->utc()->subMinutes(5),
        'ends_at' => now()->utc()->addMinutes(55),
    ]);
    PublicScheduleSetting::query()->create([
        'id' => 1,
        'is_enabled' => false,
        'run_time_wib' => '03:00',
        'authorized_until' => now()->utc()->addDays(5),
        'unattended_risk_accepted' => false,
        'version' => 1,
    ]);

    // Low-level I/O pre-socket authorization MUST reject trigger='scheduled' (NO fallback to manual session!)
    $gate = app(PublicPilotGate::class);
    $scheduledEndpoint = HttpsEndpoint::publicHost('poedak.gresikkab.go.id', '172.67.75.136', '/', 'scheduled');
    expect($scheduledEndpoint->trigger)->toBe('scheduled');
    expect(fn () => $gate->assertTransportAuthorizedForTrigger('scheduled', 'poedak.gresikkab.go.id', '/'))
        ->toThrow(DomainException::class);
    expect(fn () => (new PinnedHttpsTransport)->assertEndpointAuthorized($scheduledEndpoint))
        ->toThrow(DomainException::class);
    expect(fn () => (new PinnedTlsCertificateInspector)->assertEndpointAuthorized($scheduledEndpoint))
        ->toThrow(DomainException::class);

    // Queued scheduled scan, B03, and B04 jobs ALL cancel with 0 DNS/HTTP/TLS
    $dns = new class implements DnsResolver
    {
        public int $calls = 0;

        public function resolve(string $host): array
        {
            $this->calls++;

            return ['172.67.75.136'];
        }
    };
    $http = new class implements HttpsFetcher
    {
        public int $calls = 0;

        public function fetch(HttpsEndpoint $endpoint, string $identity): array
        {
            $this->calls++;

            return ['status' => 200, 'body' => '', 'truncated' => false, 'error' => null, 'user_agent' => 'ua', 'location' => null, 'content_type' => 'text/html'];
        }
    };
    $tls = new class implements TlsCertificateInspector
    {
        public int $calls = 0;

        public function inspect(HttpsEndpoint $endpoint): array
        {
            $this->calls++;

            return ['handshake_ok' => true, 'checked_at' => now()->utc(), 'valid_from' => null, 'valid_to' => null, 'days_remaining' => 60, 'hostname_matches' => true, 'chain_valid' => true, 'issuer_cn' => null, 'subject_cn' => null, 'san_entries' => [], 'failure_code' => null];
        }
    };
    app()->instance(DnsResolver::class, $dns);
    app()->instance(HttpsFetcher::class, $http);
    app()->instance(TlsCertificateInspector::class, $tls);

    $target = Target::factory()->create(['host' => 'poedak.gresikkab.go.id', 'path' => '/', 'is_active' => true, 'scope_notes' => 'Scope']);
    $scan = Scan::query()->create(['target_id' => $target->id, 'target_path' => '/', 'trigger' => 'scheduled', 'status' => 'queued', 'checker_version' => 'public-transport-1.0.0', 'configuration' => ['mode' => 'public', 'target_path' => '/']]);
    $avail = AvailabilityCheck::query()->create(['target_id' => $target->id, 'target_path' => '/', 'target_url' => 'https://poedak.gresikkab.go.id/', 'trigger' => 'scheduled', 'status' => 'queued']);
    $cert = CertificateCheck::query()->create(['target_id' => $target->id, 'host_snapshot' => $target->host, 'trigger' => 'scheduled', 'status' => 'queued']);

    (new RunPublicScan($scan->id))->handle(app(PublicScanRunner::class));
    (new RunAvailabilityCheck($avail->id))->handle(app(AvailabilityCheckRunner::class));
    (new RunCertificateCheck($cert->id))->handle(app(CertificateCheckRunner::class));

    expect($scan->fresh()->status)->toBe('cancelled')
        ->and($avail->fresh()->status)->toBe('cancelled')
        ->and($cert->fresh()->status)->toBe('cancelled')
        ->and($dns->calls)->toBe(0)
        ->and($http->calls)->toBe(0)
        ->and($tls->calls)->toBe(0);
});

test('authorization revoked while waiting in cooldown cancels before DNS/HTTP/TLS even if the other gate remains active', function () {
    $user = bootIsolatedStrictTriggerDb();

    // Both gates initially active
    $manualSession = PublicScanSession::query()->create([
        'user_id' => $user->id,
        'actor_identifier' => 'operator:1',
        'scope_domains' => ['gresikkab.go.id'],
        'approval_reference' => 'Ref',
        'risk_accepted' => true,
        'risk_acknowledgement_text' => 'Active manual',
        'starts_at' => now()->utc()->subMinutes(5),
        'ends_at' => now()->utc()->addMinutes(55),
    ]);
    $scheduleSetting = PublicScheduleSetting::query()->create([
        'id' => 1,
        'is_enabled' => true,
        'run_time_wib' => '03:00',
        'authorized_until' => now()->utc()->addDays(5),
        'unattended_risk_accepted' => true,
        'unattended_risk_text' => 'Active schedule',
        'approval_reference' => 'Ref',
        'version' => 1,
    ]);

    $dns = new class implements DnsResolver
    {
        public int $calls = 0;

        public function resolve(string $host): array
        {
            $this->calls++;

            return ['172.67.75.136'];
        }
    };
    $http = new class implements HttpsFetcher
    {
        /** @var list<string> */
        public array $triggers = [];

        public function fetch(HttpsEndpoint $endpoint, string $identity): array
        {
            $this->triggers[] = $endpoint->trigger;

            return ['status' => 200, 'body' => '<html><title>OK</title></html>', 'truncated' => false, 'error' => null, 'user_agent' => 'ua', 'location' => null, 'content_type' => 'text/html'];
        }
    };
    $tls = new class implements TlsCertificateInspector
    {
        /** @var list<string> */
        public array $triggers = [];

        public function inspect(HttpsEndpoint $endpoint): array
        {
            $this->triggers[] = $endpoint->trigger;

            return ['handshake_ok' => true, 'checked_at' => now()->utc(), 'valid_from' => null, 'valid_to' => null, 'days_remaining' => 60, 'hostname_matches' => true, 'chain_valid' => true, 'issuer_cn' => null, 'subject_cn' => null, 'san_entries' => [], 'failure_code' => null];
        }
    };
    app()->instance(DnsResolver::class, $dns);
    app()->instance(HttpsFetcher::class, $http);
    app()->instance(TlsCertificateInspector::class, $tls);

    $target = Target::factory()->create(['host' => 'poedak.gresikkab.go.id', 'path' => '/', 'is_active' => true, 'scope_notes' => 'Scope']);
    // Recent finished scan triggers cooldown sleep
    Scan::query()->create(['target_id' => $target->id, 'target_path' => '/other', 'trigger' => 'manual', 'status' => 'completed', 'checker_version' => 'public-transport-1.0.0', 'finished_at' => now()->utc()]);

    // 1. Manual scan sleeps for cooldown -> manual session revoked DURING sleep (while schedule stays active!) -> cancels with 0 DNS/HTTP
    Sleep::fake();
    Sleep::whenFakingSleep(function () use ($manualSession): void {
        $manualSession->update(['revoked_at' => now()->utc()]);
    });
    $manualScan = Scan::query()->create(['target_id' => $target->id, 'target_path' => '/', 'trigger' => 'manual', 'status' => 'queued', 'checker_version' => 'public-transport-1.0.0', 'configuration' => ['mode' => 'public', 'target_path' => '/']]);
    (new RunPublicScan($manualScan->id))->handle(app(PublicScanRunner::class));

    expect($manualScan->fresh()->status)->toBe('cancelled')
        ->and($dns->calls)->toBe(0)
        ->and($http->triggers)->toBe([]);

    // 2. Restore manual session, then scheduled cert check sleeps for cooldown -> schedule disabled DURING sleep (while manual stays active!) -> cancels with 0 DNS/TLS
    $manualSession->update(['revoked_at' => null]);
    Sleep::fake();
    Sleep::whenFakingSleep(function () use ($scheduleSetting): void {
        $scheduleSetting->update(['is_enabled' => false]);
    });
    $schedCert = CertificateCheck::query()->create(['target_id' => $target->id, 'host_snapshot' => $target->host, 'trigger' => 'scheduled', 'status' => 'queued']);
    (new RunCertificateCheck($schedCert->id))->handle(app(CertificateCheckRunner::class));

    expect($schedCert->fresh()->status)->toBe('cancelled')
        ->and($dns->calls)->toBe(0)
        ->and($tls->triggers)->toBe([]);

    // 3. Re-enable schedule, disable manual -> verify HttpsEndpoint carries trigger='scheduled' all the way into fetcher & inspector
    $manualSession->update(['revoked_at' => now()->utc()]);
    $scheduleSetting->update(['is_enabled' => true]);
    Sleep::fake();
    $schedScan = Scan::query()->create(['target_id' => $target->id, 'target_path' => '/', 'trigger' => 'scheduled', 'status' => 'queued', 'checker_version' => 'public-transport-1.0.0', 'configuration' => ['mode' => 'public', 'target_path' => '/']]);
    $schedCert2 = CertificateCheck::query()->create(['target_id' => $target->id, 'host_snapshot' => $target->host, 'trigger' => 'scheduled', 'status' => 'queued']);
    (new RunPublicScan($schedScan->id))->handle(app(PublicScanRunner::class));
    (new RunCertificateCheck($schedCert2->id))->handle(app(CertificateCheckRunner::class));

    expect($http->triggers)->toBe(['scheduled', 'scheduled'])
        ->and($tls->triggers)->toBe(['scheduled']);
});

test('SystemDnsResolver authorizes strictly by trigger so scheduled jobs resolve without a manual session and manual jobs never fall back to schedule', function () {
    $user = bootIsolatedStrictTriggerDb();

    // Schedule ACTIVE, Manual session INACTIVE
    $scheduleSetting = PublicScheduleSetting::query()->create([
        'id' => PublicScheduleSetting::SINGLETON_ID,
        'is_enabled' => true,
        'run_time_wib' => '07:00',
        'authorized_until' => now()->addDays(5)->utc(),
        'unattended_risk_accepted' => true,
        'approval_reference' => 'Persetujuan jadwal harian Mas Aris',
    ]);

    $resolver = new SystemDnsResolver;

    expect($resolver)->toBeInstanceOf(TriggerAwareDnsResolver::class);
    // Scheduled trigger passes authorization gate without a manual session
    expect(fn () => $resolver->assertAuthorizedForTrigger('poedak.gresikkab.go.id', 'scheduled'))->not->toThrow(DomainException::class);
    // Manual trigger is strictly rejected even though schedule is active
    expect(fn () => $resolver->assertAuthorizedForTrigger('poedak.gresikkab.go.id', 'manual'))->toThrow(DomainException::class);

    // Now reverse: Manual session ACTIVE, Schedule INACTIVE
    $scheduleSetting->update(['is_enabled' => false]);
    PublicScanSession::query()->create([
        'user_id' => $user->id,
        'actor_identifier' => 'operator:'.$user->id,
        'scope_domains' => ['gresikkab.go.id'],
        'approval_reference' => 'Ref',
        'risk_accepted' => true,
        'risk_acknowledgement_text' => 'Manual session active.',
        'starts_at' => now()->subMinute()->utc(),
        'ends_at' => now()->addMinutes(60)->utc(),
    ]);

    expect(fn () => $resolver->assertAuthorizedForTrigger('poedak.gresikkab.go.id', 'manual'))->not->toThrow(DomainException::class);
    expect(fn () => $resolver->assertAuthorizedForTrigger('poedak.gresikkab.go.id', 'scheduled'))->toThrow(DomainException::class);
});
