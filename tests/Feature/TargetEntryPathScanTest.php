<?php

use App\Jobs\RunPublicScan;
use App\Models\Observation;
use App\Models\Scan;
use App\Models\Target;
use App\Models\User;
use App\Network\DnsResolver;
use App\Network\HttpsEndpoint;
use App\Network\HttpsFetcher;
use App\Scanning\PublicDatasetBootstrapper;
use App\Scanning\PublicScanRunner;
use App\Scanning\Reservation\ReservationGate;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Sleep;

afterEach(function (): void {
    if (DB::getDefaultConnection() === 'public_path_test') {
        DB::disconnect('public_path_test');
        DB::setDefaultConnection('sqlite');
        DB::purge('public_path_test');
    }
});

function bootIsolatedPublicPathDb(): User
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
        'database.connections.public_path_test' => [
            'driver' => 'sqlite',
            'url' => '',
            'database' => ':memory:',
            'prefix' => '',
            'foreign_key_constraints' => true,
        ],
    ]);

    DB::purge('public_path_test');
    DB::setDefaultConnection('public_path_test');
    app(PublicDatasetBootstrapper::class)->initializeInMemoryForTesting('public_path_test');
    Artisan::call('migrate', [
        '--database' => 'public_path_test',
        '--force' => true,
        '--no-interaction' => true,
    ]);

    app()->instance(ReservationGate::class, new ReservationGate(1, 1, 0));

    return User::factory()->create();
}

/**
 * @return array{0: object, 1: object}
 */
function bindPublicPathDoubles(): array
{
    $dns = new class implements DnsResolver
    {
        public int $calls = 0;

        public function resolve(string $host): array
        {
            $this->calls++;

            return ['172.67.75.136', '104.26.6.83'];
        }
    };

    $http = new class implements HttpsFetcher
    {
        /** @var list<array{url: string, path: string, identity: string}> */
        public array $requests = [];

        public function fetch(HttpsEndpoint $endpoint, string $identity): array
        {
            $this->requests[] = [
                'url' => $endpoint->url(),
                'path' => $endpoint->path,
                'identity' => $identity,
            ];

            return [
                'status' => 200,
                'body' => '<html><head><title>Layanan MPP Gresik</title></head><body><p>Halaman layanan publik.</p></body></html>',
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

test('creating target with bare host defaults path to / and creating with full HTTPS URL splits host and path', function () {
    $user = bootIsolatedPublicPathDb();

    // 1. Bare host -> path = /
    $this->actingAs($user)
        ->post(route('targets.store'), [
            'host' => 'poedak.gresikkab.go.id',
            'label' => 'POEDAK',
            'scope_notes' => 'Scope Gresik',
        ])
        ->assertRedirect();

    $bare = Target::query()->where('host', 'poedak.gresikkab.go.id')->firstOrFail();
    expect($bare->path)->toBe('/')
        ->and($bare->entryUrl())->toBe('https://poedak.gresikkab.go.id/');

    // 2. Full HTTPS URL -> separate host + path
    $this->actingAs($user)
        ->post(route('targets.store'), [
            'host' => 'https://mpp.gresikkab.go.id/layanan',
            'label' => 'MPP Layanan',
            'scope_notes' => 'Scope Gresik',
        ])
        ->assertRedirect();

    $withPath = Target::query()->where('host', 'mpp.gresikkab.go.id')->firstOrFail();
    expect($withPath->host)->toBe('mpp.gresikkab.go.id')
        ->and($withPath->path)->toBe('/layanan')
        ->and($withPath->entryUrl())->toBe('https://mpp.gresikkab.go.id/layanan');

    // Duplicate host entered with another path must be rejected (no duplicate target)
    $this->actingAs($user)
        ->post(route('targets.store'), [
            'host' => 'https://mpp.gresikkab.go.id/portal',
            'scope_notes' => 'Duplicate',
        ])
        ->assertSessionHasErrors('host');
    expect(Target::query()->where('host', 'mpp.gresikkab.go.id')->count())->toBe(1);

    // Activate & start session -> detail page shows "Akan diperiksa: https://mpp.gresikkab.go.id/layanan" before Scan Publik
    $this->actingAs($user)
        ->post(route('targets.activate', $withPath), ['version' => $withPath->version])
        ->assertRedirect();
    $this->actingAs($user)
        ->post(route('public-scan-sessions.store'), ['duration_minutes' => 60, 'risk_accepted' => '1'])
        ->assertRedirect();

    $response = $this->actingAs($user)
        ->get(route('targets.show', $withPath))
        ->assertOk()
        ->assertSee('Akan diperiksa:')
        ->assertSee('https://mpp.gresikkab.go.id/layanan')
        ->assertSee('Scan halaman ini');

    $html = (string) $response->getContent();
    expect(strpos($html, 'Akan diperiksa:'))->toBeLessThan(strpos($html, '>Scan halaman ini</button>'));
});

test('editing existing MPP target path to /layanan updates in place, preserves old / scan history, and snapshots queued job path', function () {
    Sleep::fake();
    Queue::fake();
    $user = bootIsolatedPublicPathDb();
    [$dns, $http] = bindPublicPathDoubles();

    // Existing target MPP on / with a historical scan (no target_path in old configuration, like real Scan #7)
    $mpp = Target::factory()->create([
        'host' => 'mpp.gresikkab.go.id',
        'path' => '/',
        'label' => 'mpp',
        'scope_notes' => 'Subdomain resmi gresikkab.go.id',
        'is_active' => true,
    ]);

    $legacyScan = Scan::query()->create([
        'target_id' => $mpp->id,
        'trigger' => 'manual',
        'status' => 'partial',
        'started_at' => now()->utc()->subMinutes(30),
        'finished_at' => now()->utc()->subMinutes(29),
        'checker_version' => 'content-rules-1.0.0',
        'configuration' => ['mode' => 'public'],
    ]);
    Observation::query()->create([
        'scan_id' => $legacyScan->id,
        'identity' => 'regular_user',
        'requested_url' => 'https://mpp.gresikkab.go.id/',
        'request_time' => now()->utc()->subMinutes(30),
        'duration_ms' => 1000,
        'response_status' => 200,
        'html_title' => 'MPP Gresik',
        'selected_text_snippet' => 'Beranda MPP',
        'analysis_status' => 'no_signal',
        'analysis_reason' => 'No signal',
        'analysis_rule_version' => 'content-rules-1.0.0',
    ]);

    // Edit existing MPP target path to /layanan (no duplicate target created)
    $this->actingAs($user)
        ->patch(route('targets.update', $mpp), [
            'version' => $mpp->version,
            'label' => 'mpp',
            'path' => '/layanan',
            'scope_notes' => 'Subdomain resmi gresikkab.go.id',
        ])
        ->assertRedirect(route('targets.show', $mpp));

    $mpp->refresh();
    expect(Target::count())->toBe(1)
        ->and($mpp->path)->toBe('/layanan')
        ->and($mpp->entryUrl())->toBe('https://mpp.gresikkab.go.id/layanan');

    // Old Scan #legacy must remain untouched and labeled with /
    $this->actingAs($user)
        ->get(route('scans.show', $legacyScan))
        ->assertOk()
        ->assertSee('https://mpp.gresikkab.go.id/')
        ->assertDontSee('https://mpp.gresikkab.go.id/layanan');

    $this->actingAs($user)
        ->get(route('scans.index'))
        ->assertOk()
        ->assertSee('mpp.gresikkab.go.id')
        ->assertDontSee('/layanan');

    // Start bounded session & queue Scan Publik while target path is /layanan
    $this->actingAs($user)
        ->post(route('public-scan-sessions.store'), ['duration_minutes' => 60, 'risk_accepted' => '1'])
        ->assertRedirect();

    $this->actingAs($user)
        ->post(route('targets.scans.public', $mpp))
        ->assertRedirect(route('targets.show', $mpp));

    $queuedScan = Scan::query()->whereKeyNot($legacyScan->id)->firstOrFail();
    expect($queuedScan->status)->toBe('queued')
        ->and($queuedScan->configuration['target_path'])->toBe('/layanan')
        ->and($queuedScan->configuration['target_url'])->toBe('https://mpp.gresikkab.go.id/layanan');

    // Edit target path AFTER job is queued -> must NOT mutate already-queued scan!
    $this->actingAs($user)
        ->patch(route('targets.update', $mpp), [
            'version' => $mpp->version,
            'label' => 'mpp',
            'path' => '/portal-lain',
            'scope_notes' => 'Subdomain resmi gresikkab.go.id',
        ])
        ->assertRedirect(route('targets.show', $mpp));

    expect($mpp->fresh()->path)->toBe('/portal-lain');

    // Process queued job -> BOTH identities must fetch the snapshotted /layanan URL ONLY
    (new RunPublicScan($queuedScan->id))->handle(app(PublicScanRunner::class));

    expect($queuedScan->fresh()->status)->toBe('completed')
        ->and($dns->calls)->toBe(2)
        ->and($http->requests)->toBe([
            ['url' => 'https://mpp.gresikkab.go.id/layanan', 'path' => '/layanan', 'identity' => 'regular_user'],
            ['url' => 'https://mpp.gresikkab.go.id/layanan', 'path' => '/layanan', 'identity' => 'bot_simulated'],
        ]);

    $obsUrls = $queuedScan->observations()->orderBy('id')->pluck('requested_url')->all();
    expect($obsUrls)->toBe([
        'https://mpp.gresikkab.go.id/layanan',
        'https://mpp.gresikkab.go.id/layanan',
    ]);

    // New scan detail shows /layanan, old scan still shows /
    $this->actingAs($user)
        ->get(route('scans.show', $queuedScan))
        ->assertOk()
        ->assertSee('https://mpp.gresikkab.go.id/layanan');

    $this->actingAs($user)
        ->get(route('scans.show', $legacyScan))
        ->assertOk()
        ->assertSee('https://mpp.gresikkab.go.id/')
        ->assertDontSee('https://mpp.gresikkab.go.id/layanan');
});

test('dangerous inputs on create/edit and spoofed domain URLs are rejected without DNS or HTTP', function () {
    Queue::fake();
    $user = bootIsolatedPublicPathDb();
    [$dns, $http] = bindPublicPathDoubles();

    foreach ([
        'http://mpp.gresikkab.go.id/layanan',
        'https://user:pass@mpp.gresikkab.go.id/layanan',
        'https://mpp.gresikkab.go.id:8443/layanan',
        'https://mpp.gresikkab.go.id/layanan?a=1',
        'https://mpp.gresikkab.go.id/layanan#top',
        'https://mpp.gresikkab.go.id/../admin',
        'https://mpp.gresikkab.go.id//layanan',
        'https://mpp.gresikkab.go.id/%2e%2e/admin',
    ] as $badInput) {
        $this->actingAs($user)
            ->post(route('targets.store'), ['host' => $badInput, 'scope_notes' => 'Test'])
            ->assertSessionHasErrors('host');
    }
    expect(Target::count())->toBe(0);

    // Valid target, then bad path edit must be rejected
    $target = Target::factory()->create(['host' => 'mpp.gresikkab.go.id', 'path' => '/', 'is_active' => true, 'scope_notes' => 'Scope']);
    foreach (['layanan', '/layanan?x=1', '/layanan#frag', '/../admin', '//layanan', '/%2e%2e'] as $badPath) {
        $this->actingAs($user)
            ->patch(route('targets.update', $target), [
                'version' => $target->version,
                'path' => $badPath,
                'scope_notes' => 'Scope',
            ])
            ->assertSessionHasErrors('path');
    }
    expect($target->fresh()->path)->toBe('/');

    // Spoofed domain with valid HTTPS URL path can be registered only as inactive, and Scan Publik rejects it
    $this->actingAs($user)
        ->post(route('public-scan-sessions.store'), ['duration_minutes' => 60, 'risk_accepted' => '1'])
        ->assertRedirect();
    $spoof = Target::factory()->create(['host' => 'evilgresikkab.go.id', 'path' => '/layanan', 'is_active' => true, 'scope_notes' => 'Spoof']);

    $this->actingAs($user)
        ->post(route('targets.scans.public', $spoof))
        ->assertSessionHasErrors('scan');

    expect(Scan::count())->toBe(0)
        ->and($dns->calls)->toBe(0)
        ->and($http->requests)->toBe([]);
});

test('fixture dataset rejects Scan Publik even when target has a custom path', function () {
    $user = User::factory()->create();
    $target = Target::factory()->create([
        'host' => 'mpp.gresikkab.go.id',
        'path' => '/layanan',
        'is_active' => true,
        'scope_notes' => 'Demo fixture',
    ]);

    $this->actingAs($user)
        ->get(route('targets.show', $target))
        ->assertOk()
        ->assertSee('Antrekan scan fixture')
        ->assertDontSee('Scan Publik')
        ->assertDontSee('Akan diperiksa:');

    $this->actingAs($user)
        ->post(route('targets.scans.public', $target))
        ->assertSessionHasErrors('scan');

    expect(Scan::count())->toBe(0);
});
