<?php

use App\Jobs\RunPublicScan;
use App\Models\PublicScanSession;
use App\Models\Scan;
use App\Models\Target;
use App\Models\User;
use App\Network\DnsResolver;
use App\Network\HttpsEndpoint;
use App\Network\HttpsFetcher;
use App\Scanning\PublicDatasetBootstrapper;
use App\Scanning\PublicNetworkConfigLoader;
use App\Scanning\PublicPilotGate;
use App\Scanning\PublicScanRunner;
use App\Scanning\Reservation\ReservationGate;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Sleep;
use Symfony\Component\Process\Process;

afterEach(function (): void {
    if (DB::getDefaultConnection() === 'public_ui_test') {
        DB::disconnect('public_ui_test');
        DB::setDefaultConnection('sqlite');
        DB::purge('public_ui_test');
    }
});

/**
 * @return array<string, mixed>
 */
function domainScopeApproval(array $overrides = []): array
{
    return array_replace([
        'allowed_domains' => ['gresikkab.go.id'],
        'reference' => 'Persetujuan cakupan subdomain gresikkab.go.id oleh Mas Aris (konfirmasi Dicky)',
        'method' => 'GET',
        'path' => '/',
        'port' => 443,
        'delay_seconds' => 2,
        'concurrency' => 1,
        'max_requests' => 2,
        'redirects' => false,
        'private_evidence' => true,
        'max_session_minutes' => 120,
    ], $overrides);
}

function bootIsolatedPublicUiDb(bool $enableDomainScope = true): User
{
    config()->set([
        'scanning.dataset' => 'public',
        'scanning.reservations_enabled' => true,
        'public-network.enabled' => $enableDomainScope,
        'public-network.transport_verified' => false,
        'public-network.approval' => $enableDomainScope ? domainScopeApproval() : null,
        'database.connections.public_ui_test' => [
            'driver' => 'sqlite',
            'url' => '',
            'database' => ':memory:',
            'prefix' => '',
            'foreign_key_constraints' => true,
        ],
    ]);

    DB::purge('public_ui_test');
    DB::setDefaultConnection('public_ui_test');
    app(PublicDatasetBootstrapper::class)->initializeInMemoryForTesting('public_ui_test');
    Artisan::call('migrate', [
        '--database' => 'public_ui_test',
        '--force' => true,
        '--no-interaction' => true,
    ]);

    app()->instance(ReservationGate::class, new ReservationGate(1, 1, 0));

    return User::factory()->create();
}

/**
 * @return array{0: object, 1: object}
 */
function bindPublicUiTransportDoubles(int $status = 200): array
{
    $dns = new class implements DnsResolver
    {
        public int $calls = 0;

        public function resolve(string $host): array
        {
            $this->calls++;

            return ['104.26.7.83', '2606:4700:20::681a:753'];
        }
    };
    $http = new class($status) implements HttpsFetcher
    {
        /** @var list<array{0: HttpsEndpoint, 1: string}> */
        public array $requests = [];

        public function __construct(private int $status) {}

        public function fetch(HttpsEndpoint $endpoint, string $identity): array
        {
            $this->requests[] = [$endpoint, $identity];

            return [
                'status' => $this->status,
                'body' => '<html><head><title>Beranda Subdomain Gresik</title></head><body><p>Layanan publik sintetis.</p></body></html>',
                'truncated' => false,
                'error' => null,
                'user_agent' => 'test-ua',
                'location' => null,
                'content_type' => 'text/html; charset=utf-8',
            ];
        }
    };

    app()->instance(DnsResolver::class, $dns);
    app()->instance(HttpsFetcher::class, $http);

    return [$dns, $http];
}

test('fixture demo dataset hides Scan Publik UI and rejects public session and scan endpoints', function () {
    $user = User::factory()->create();
    $target = Target::factory()->create(['host' => 'poedak.gresikkab.go.id', 'is_active' => true, 'scope_notes' => 'Demo']);

    $this->actingAs($user)
        ->get(route('targets.show', $target))
        ->assertOk()
        ->assertSee('Antrekan scan fixture')
        ->assertDontSee('Scan Publik')
        ->assertDontSee('Aktifkan Sesi Scan Publik');

    $this->actingAs($user)
        ->post(route('public-scan-sessions.store'), ['duration_minutes' => 60, 'risk_accepted' => '1'])
        ->assertSessionHasErrors('public_session');

    $this->actingAs($user)
        ->post(route('targets.scans.public', $target))
        ->assertSessionHasErrors('scan');

    expect(Scan::count())->toBe(0);
});

test('guests are redirected to login and CSRF is enforced on public session and scan routes', function () {
    $user = bootIsolatedPublicUiDb();
    $target = Target::factory()->create(['host' => 'baru.gresikkab.go.id', 'is_active' => true, 'scope_notes' => 'Scope Gresik']);

    $this->post(route('public-scan-sessions.store'))->assertRedirect(route('login'));
    $this->post(route('targets.scans.public', $target))->assertRedirect(route('login'));

    $this->app->bind(PreventRequestForgery::class, fn ($app) => new class($app, $app['encrypter']) extends PreventRequestForgery
    {
        protected function runningUnitTests()
        {
            return false;
        }
    });

    $this->actingAs($user)
        ->post(route('public-scan-sessions.store'), ['duration_minutes' => 60, 'risk_accepted' => '1'])
        ->assertStatus(419);

    $this->actingAs($user)
        ->post(route('targets.scans.public', $target))
        ->assertStatus(419);

    expect(PublicScanSession::count())->toBe(0)
        ->and(Scan::count())->toBe(0);
});

test('operator can start bounded risk-accepted UI session, register subdomain, queue Scan Publik, process job, and view results', function () {
    Sleep::fake();
    Queue::fake();
    $user = bootIsolatedPublicUiDb();
    [$dns, $http] = bindPublicUiTransportDoubles();

    // 1. Without risk acceptance checkbox -> rejected
    $this->actingAs($user)
        ->post(route('public-scan-sessions.store'), ['duration_minutes' => 60])
        ->assertSessionHasErrors('risk_accepted');
    expect(PublicScanSession::count())->toBe(0);

    // 2. Duration above 120 minutes -> rejected
    $this->actingAs($user)
        ->post(route('public-scan-sessions.store'), ['duration_minutes' => 240, 'risk_accepted' => '1'])
        ->assertSessionHasErrors('duration_minutes');

    // 3. Valid risk-accepted session (60 minutes) -> recorded cleanly while T05 transport_verified stays false
    $this->actingAs($user)
        ->post(route('public-scan-sessions.store'), ['duration_minutes' => 60, 'risk_accepted' => '1'])
        ->assertRedirect();

    $session = PublicScanSession::query()->first();
    expect($session)->not->toBeNull()
        ->and($session->user_id)->toBe($user->id)
        ->and($session->risk_accepted)->toBeTrue()
        ->and($session->scope_domains)->toBe(['gresikkab.go.id'])
        ->and(config('public-network.transport_verified'))->toBeFalse();

    // 4. Register new subdomain under gresikkab.go.id via UI & activate
    $this->actingAs($user)
        ->post(route('targets.store'), [
            'host' => 'layanan-baru.gresikkab.go.id',
            'label' => 'Layanan Baru Gresik',
            'scope_notes' => 'Subdomain publik gresikkab.go.id HTTPS GET /',
        ])
        ->assertRedirect();

    $target = Target::query()->where('host', 'layanan-baru.gresikkab.go.id')->firstOrFail();
    expect($target->is_active)->toBeFalse();

    $this->actingAs($user)
        ->post(route('targets.activate', $target), ['version' => $target->version])
        ->assertRedirect(route('targets.show', $target));

    // 5. Detail page shows Scan Publik button (NOT fixture scan button)
    $this->actingAs($user)
        ->get(route('targets.show', $target))
        ->assertOk()
        ->assertSee('Scan Publik')
        ->assertDontSee('Antrekan scan fixture');

    // 6. Click Scan Publik -> queues RunPublicScan job
    $this->actingAs($user)
        ->post(route('targets.scans.public', $target))
        ->assertRedirect(route('targets.show', $target));

    $scan = Scan::query()->firstOrFail();
    expect($scan->status)->toBe('queued')
        ->and($scan->configuration['mode'])->toBe('public')
        ->and($scan->configuration['public_session_id'])->toBe($session->id);

    Queue::assertPushedOn('scans', RunPublicScan::class, fn (RunPublicScan $job): bool => $job->scanId === $scan->id);

    // 7. Double-click while queued -> rejected without creating second scan
    $this->actingAs($user)
        ->post(route('targets.scans.public', $target))
        ->assertSessionHasErrors('scan');
    expect(Scan::count())->toBe(1);

    // 8. Process queued job via shared PublicScanRunner -> 2 identities stored & viewable in browser
    (new RunPublicScan($scan->id))->handle(app(PublicScanRunner::class));

    expect($scan->fresh()->status)->toBe('completed')
        ->and($scan->observations()->count())->toBe(2)
        ->and($dns->calls)->toBe(2)
        ->and($http->requests)->toHaveCount(2);

    $this->actingAs($user)
        ->get(route('scans.show', $scan))
        ->assertOk()
        ->assertSee('layanan-baru.gresikkab.go.id')
        ->assertSee('Beranda Subdomain Gresik')
        ->assertSee('no_signal');
});

test('Scan Publik rejects external domains, suffix spoofing, bare apex, inactive targets, and expired or revoked sessions', function (string $host) {
    Queue::fake();
    $user = bootIsolatedPublicUiDb();
    [$dns, $http] = bindPublicUiTransportDoubles();

    $this->actingAs($user)
        ->post(route('public-scan-sessions.store'), ['duration_minutes' => 60, 'risk_accepted' => '1'])
        ->assertRedirect();

    $target = Target::factory()->create(['host' => $host, 'is_active' => true, 'scope_notes' => 'Test host']);

    $this->actingAs($user)
        ->post(route('targets.scans.public', $target))
        ->assertSessionHasErrors('scan');

    expect(Scan::count())->toBe(0)
        ->and($dns->calls)->toBe(0)
        ->and($http->requests)->toBe([]);
})->with([
    'gresikkab.go.id',
    'evilgresikkab.go.id',
    'gresikkab.go.id.attacker.test',
    'example.org',
]);

test('expired or revoked public session blocks both dispatch and already-queued job before DNS', function () {
    Queue::fake();
    $user = bootIsolatedPublicUiDb();
    [$dns, $http] = bindPublicUiTransportDoubles();

    $this->actingAs($user)
        ->post(route('public-scan-sessions.store'), ['duration_minutes' => 60, 'risk_accepted' => '1'])
        ->assertRedirect();

    $session = PublicScanSession::query()->firstOrFail();
    $target = Target::factory()->create(['host' => 'cek.gresikkab.go.id', 'is_active' => true, 'scope_notes' => 'Scope']);

    // Queue while session active
    $this->actingAs($user)
        ->post(route('targets.scans.public', $target))
        ->assertRedirect();
    $scan = Scan::query()->firstOrFail();

    // Revoke session via UI before worker runs
    $this->actingAs($user)
        ->post(route('public-scan-sessions.revoke', $session))
        ->assertRedirect();

    expect($session->fresh()->revoked_at)->not->toBeNull()
        ->and(app(PublicPilotGate::class)->issues())->not->toBe([]);

    // Queued job must cancel without any DNS/HTTP
    (new RunPublicScan($scan->id))->handle(app(PublicScanRunner::class));
    expect($scan->fresh()->status)->toBe('cancelled')
        ->and($dns->calls)->toBe(0)
        ->and($http->requests)->toBe([]);

    // New dispatch after revoke is also rejected
    $this->actingAs($user)
        ->post(route('targets.scans.public', $target))
        ->assertSessionHasErrors('scan');
    expect(Scan::count())->toBe(1);

    // Expired session row directly in DB also fails gate
    PublicScanSession::query()->create([
        'user_id' => $user->id,
        'actor_identifier' => 'operator:'.$user->id,
        'scope_domains' => ['gresikkab.go.id'],
        'approval_reference' => 'expired test',
        'risk_accepted' => true,
        'risk_acknowledgement_text' => 'ack',
        'starts_at' => now()->utc()->subHours(3),
        'ends_at' => now()->utc()->subHour(),
    ]);
    expect(app(PublicPilotGate::class)->issues())->not->toBe([]);
});

test('inactive target cannot be queued and deactivating a target cancels queued public scan before DNS', function () {
    Queue::fake();
    $user = bootIsolatedPublicUiDb();
    [$dns, $http] = bindPublicUiTransportDoubles();

    $this->actingAs($user)
        ->post(route('public-scan-sessions.store'), ['duration_minutes' => 60, 'risk_accepted' => '1'])
        ->assertRedirect();

    $inactive = Target::factory()->create(['host' => 'nonaktif.gresikkab.go.id', 'is_active' => false, 'scope_notes' => 'Scope']);
    $this->actingAs($user)
        ->post(route('targets.scans.public', $inactive))
        ->assertSessionHasErrors('scan');
    expect(Scan::count())->toBe(0);

    $active = Target::factory()->create(['host' => 'berubah.gresikkab.go.id', 'is_active' => true, 'scope_notes' => 'Scope']);
    $this->actingAs($user)
        ->post(route('targets.scans.public', $active))
        ->assertRedirect();
    $scan = Scan::query()->firstOrFail();

    $active->update(['is_active' => false]);

    (new RunPublicScan($scan->id))->handle(app(PublicScanRunner::class));

    expect($scan->fresh()->status)->toBe('cancelled')
        ->and($dns->calls)->toBe(0)
        ->and($http->requests)->toBe([]);
});

test('queued public scan still enforces private-IP DNS blocking through PinnedHttpsTransport with zero HTTP fetches', function () {
    Queue::fake();
    $user = bootIsolatedPublicUiDb();

    $dns = new class implements DnsResolver
    {
        public int $calls = 0;

        public function resolve(string $host): array
        {
            $this->calls++;

            return ['127.0.0.1'];
        }
    };
    $http = new class implements HttpsFetcher
    {
        /** @var list<array{0: HttpsEndpoint, 1: string}> */
        public array $requests = [];

        public function fetch(HttpsEndpoint $endpoint, string $identity): array
        {
            $this->requests[] = [$endpoint, $identity];

            return [
                'status' => 200,
                'body' => 'should never be fetched',
                'truncated' => false,
                'error' => null,
                'user_agent' => 'test-ua',
                'location' => null,
                'content_type' => 'text/html',
            ];
        }
    };
    app()->instance(DnsResolver::class, $dns);
    app()->instance(HttpsFetcher::class, $http);

    $this->actingAs($user)
        ->post(route('public-scan-sessions.store'), ['duration_minutes' => 60, 'risk_accepted' => '1'])
        ->assertRedirect();

    $target = Target::factory()->create(['host' => 'rebind.gresikkab.go.id', 'is_active' => true, 'scope_notes' => 'Scope']);
    $this->actingAs($user)
        ->post(route('targets.scans.public', $target))
        ->assertRedirect();
    $scan = Scan::query()->firstOrFail();

    (new RunPublicScan($scan->id))->handle(app(PublicScanRunner::class));

    expect($scan->fresh()->status)->toBe('failed')
        ->and($dns->calls)->toBe(1)
        ->and($http->requests)->toBe([]);
});

test('private domain-scope approval file loads through PublicNetworkConfigLoader and rejects wildcard patterns', function () {
    $user = bootIsolatedPublicUiDb(false);
    $dir = storage_path('app/private/test-domain-scope-'.bin2hex(random_bytes(4)));
    mkdir($dir, 0700, true);
    if (PHP_OS_FAMILY === 'Windows') {
        $script = '$p=$env:GUARD_TEST_ACL_PATH; $me=[System.Security.Principal.WindowsIdentity]::GetCurrent().User.Value; & icacls.exe $p /inheritance:r /grant:r "*$($me):(OI)(CI)F" "*S-1-5-18:(OI)(CI)F" "*S-1-5-32-544:(OI)(CI)F" | Out-Null; exit $LASTEXITCODE';
        (new Process(['powershell.exe', '-NoProfile', '-NonInteractive', '-Command', $script], null, ['GUARD_TEST_ACL_PATH' => $dir], null, 10.0))->mustRun();
    } else {
        chmod($dir, 0700);
    }

    $validFile = $dir.DIRECTORY_SEPARATOR.'domain-scope.json';
    $wildcardFile = $dir.DIRECTORY_SEPARATOR.'wildcard-scope.json';

    try {
        file_put_contents($validFile, json_encode([
            'enabled' => true,
            'transport_verified' => false,
            'approval' => domainScopeApproval(),
        ], JSON_THROW_ON_ERROR));

        file_put_contents($wildcardFile, json_encode([
            'enabled' => true,
            'transport_verified' => false,
            'approval' => domainScopeApproval(['allowed_domains' => ['*.gresikkab.go.id']]),
        ], JSON_THROW_ON_ERROR));

        $loader = app(PublicNetworkConfigLoader::class);
        $wildcardResolved = $loader->loadFromFile($wildcardFile);
        expect($wildcardResolved['config_error'])->toBeNull();
        config()->set([
            'public-network.enabled' => $wildcardResolved['enabled'],
            'public-network.transport_verified' => $wildcardResolved['transport_verified'],
            'public-network.approval' => $wildcardResolved['approval'],
        ]);
        expect(app(PublicPilotGate::class)->domainScopePreSessionIssues())->not->toBe([]);

        $resolved = $loader->loadFromFile($validFile);
        expect($resolved['config_error'])->toBeNull()
            ->and($resolved['enabled'])->toBeTrue()
            ->and($resolved['transport_verified'])->toBeFalse();

        config()->set([
            'public-network.enabled' => $resolved['enabled'],
            'public-network.transport_verified' => $resolved['transport_verified'],
            'public-network.approval' => $resolved['approval'],
        ]);
        expect(app(PublicPilotGate::class)->domainScopePreSessionIssues())->toBe([])
            ->and(app(PublicPilotGate::class)->approvedDomains())->toBe(['gresikkab.go.id']);

        $this->actingAs($user)
            ->post(route('public-scan-sessions.store'), ['duration_minutes' => 30, 'risk_accepted' => '1'])
            ->assertRedirect();

        expect(app(PublicPilotGate::class)->issues())->toBe([]);
    } finally {
        @unlink($validFile);
        @unlink($wildcardFile);
        @rmdir($dir);
    }
});
