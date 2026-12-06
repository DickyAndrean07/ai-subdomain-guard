<?php

use App\Health\CertificateCheckRunner;
use App\Jobs\RunCertificateCheck;
use App\Jobs\RunPublicScan;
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
use App\Scanning\PublicScanRunner;
use App\Scanning\Reservation\RequestMutex;
use App\Scanning\Reservation\ReservationGate;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Sleep;

afterEach(function (): void {
    if (DB::getDefaultConnection() === 'unified_scan_test') {
        DB::disconnect('unified_scan_test');
        DB::setDefaultConnection('sqlite');
        DB::purge('unified_scan_test');
    }
});

function bootIsolatedUnifiedScanDb(): User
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
        'database.connections.unified_scan_test' => [
            'driver' => 'sqlite',
            'url' => '',
            'database' => ':memory:',
            'prefix' => '',
            'foreign_key_constraints' => true,
        ],
    ]);

    DB::purge('unified_scan_test');
    DB::setDefaultConnection('unified_scan_test');
    app(PublicDatasetBootstrapper::class)->initializeInMemoryForTesting('unified_scan_test');
    Artisan::call('migrate', [
        '--database' => 'unified_scan_test',
        '--force' => true,
        '--no-interaction' => true,
    ]);

    app()->instance(ReservationGate::class, new ReservationGate(1, 1, 0));
    app()->instance(RequestMutex::class, new class(sys_get_temp_dir().'/unified_scan_test_mutex', 2) extends RequestMutex
    {
        public int $calls = 0;

        public function run(Closure $request): mixed
        {
            $this->calls++;

            return $request();
        }
    });

    return User::factory()->create();
}

test('single page unified scan runs judol + reuses HTTP evidence for B03 within max_requests=2 + runs B04 once and displays 3 separate labels', function () {
    Sleep::fake();
    Queue::fake();
    $user = bootIsolatedUnifiedScanDb();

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
        public array $urls = [];

        public function fetch(HttpsEndpoint $endpoint, string $identity): array
        {
            $this->urls[] = $endpoint->url();

            return [
                'status' => 200,
                'body' => '<html><head><title>Layanan Publik Gresik</title></head><body><p>Halaman layanan resmi.</p></body></html>',
                'truncated' => false,
                'error' => null,
                'user_agent' => 'test-ua',
                'location' => null,
                'content_type' => 'text/html; charset=utf-8',
            ];
        }
    };

    $tls = new class implements TlsCertificateInspector
    {
        public int $calls = 0;

        public function inspect(HttpsEndpoint $endpoint): array
        {
            $this->calls++;

            return [
                'handshake_ok' => true,
                'checked_at' => now()->utc(),
                'valid_from' => now()->utc()->subDays(10),
                'valid_to' => now()->utc()->addDays(80),
                'days_remaining' => 80,
                'hostname_matches' => true,
                'chain_valid' => true,
                'issuer_cn' => 'Synthetic CA',
                'subject_cn' => $endpoint->host,
                'san_entries' => [$endpoint->host],
                'failure_code' => null,
            ];
        }
    };

    app()->instance(DnsResolver::class, $dns);
    app()->instance(HttpsFetcher::class, $http);
    app()->instance(TlsCertificateInspector::class, $tls);

    $target = Target::factory()->create([
        'host' => 'mpp.gresikkab.go.id',
        'path' => '/layanan',
        'is_active' => true,
        'scope_notes' => 'Scope Gresik',
    ]);

    $this->actingAs($user)
        ->post(route('public-scan-sessions.store'), ['duration_minutes' => 60, 'risk_accepted' => '1'])
        ->assertRedirect();

    // Target detail explicitly shows URL exact and unified request budget before click
    $this->actingAs($user)
        ->get(route('targets.show', $target))
        ->assertOk()
        ->assertSee('https://mpp.gresikkab.go.id/layanan')
        ->assertSee('maks 2 GET');

    // Click "Scan halaman ini"
    $this->actingAs($user)
        ->post(route('targets.scans.public', $target), ['path' => '/layanan'])
        ->assertRedirect(route('targets.show', $target));

    $scan = Scan::query()->firstOrFail();
    $avail = AvailabilityCheck::query()->where('scan_id', $scan->id)->firstOrFail();
    $cert = CertificateCheck::query()->where('unified_run_id', $scan->configuration['unified_run_id'])->firstOrFail();

    expect($avail->status)->toBe('queued')
        ->and($avail->target_url)->toBe('https://mpp.gresikkab.go.id/layanan')
        ->and($avail->unified_run_id)->toBe($scan->configuration['unified_run_id'])
        ->and($cert->status)->toBe('queued')
        ->and($cert->host_snapshot)->toBe('mpp.gresikkab.go.id')
        ->and($scan->configuration['certificate_check_id'])->toBe($cert->id);

    Queue::assertPushedOn('scans', RunPublicScan::class, fn (RunPublicScan $j): bool => $j->scanId === $scan->id);
    Queue::assertPushedOn('scans', RunCertificateCheck::class, fn (RunCertificateCheck $j): bool => $j->checkId === $cert->id);

    // Detail page while queued displays all 3 separate labels in queued state
    $this->actingAs($user)
        ->get(route('scans.show', $scan))
        ->assertOk()
        ->assertSee('Indikasi judol/SEO spam')
        ->assertSee('Ketersediaan akses')
        ->assertSee('Sertifikat TLS')
        ->assertSee('Dalam antrean');

    // Run queued scan + linked certificate job
    (new RunPublicScan($scan->id))->handle(app(PublicScanRunner::class));
    (new RunCertificateCheck($cert->id))->handle(app(CertificateCheckRunner::class));

    $scan->refresh();
    $avail->refresh();
    $cert->refresh();

    // Strictly within budget: 2 HTTP GETs total (B03 reused attempt #1 -> 0 extra GETs!) + 1 TLS handshake
    expect($scan->status)->toBe('completed')
        ->and($http->urls)->toHaveCount(2)
        ->and($tls->calls)->toBe(1)
        ->and($avail->status)->toBe('completed')
        ->and($avail->classification)->toBe('responding')
        ->and($avail->http_status)->toBe(200)
        ->and($avail->reused_from_scan)->toBeTrue()
        ->and($avail->attempt_count)->toBe(1)
        ->and($cert->status)->toBe('completed')
        ->and($cert->classification)->toBe('valid')
        ->and($cert->days_remaining)->toBe(80)
        ->and(Finding::count())->toBe(0);

    // Detail page shows 3 independent labels and never gives a single "situs aman" verdict
    $this->actingAs($user)
        ->get(route('scans.show', $scan))
        ->assertOk()
        ->assertSee('Indikasi judol/SEO spam')
        ->assertSee('Ketersediaan akses')
        ->assertSee('Sertifikat TLS')
        ->assertSee('Merespons')
        ->assertSee('Bukti HTTP scan dipakai ulang')
        ->assertSee('80 hari');
});

test('scan all registered pages queues judol + B03 per page but B04 only ONCE per hostname', function () {
    Sleep::fake();
    Queue::fake();
    $user = bootIsolatedUnifiedScanDb();

    $dns = new class implements DnsResolver
    {
        public function resolve(string $host): array
        {
            return ['172.67.75.136'];
        }
    };

    $http = new class implements HttpsFetcher
    {
        public function fetch(HttpsEndpoint $endpoint, string $identity): array
        {
            return [
                'status' => 200,
                'body' => '<html><head><title>Halaman</title></head><body>OK</body></html>',
                'truncated' => false,
                'error' => null,
                'user_agent' => 'test-ua',
                'location' => null,
                'content_type' => 'text/html',
            ];
        }
    };

    $tls = new class implements TlsCertificateInspector
    {
        public int $calls = 0;

        public function inspect(HttpsEndpoint $endpoint): array
        {
            $this->calls++;

            return [
                'handshake_ok' => true,
                'checked_at' => now()->utc(),
                'valid_from' => now()->utc()->subDays(5),
                'valid_to' => now()->utc()->addDays(20),
                'days_remaining' => 20,
                'hostname_matches' => true,
                'chain_valid' => true,
                'issuer_cn' => 'Synthetic CA',
                'subject_cn' => $endpoint->host,
                'san_entries' => [$endpoint->host],
                'failure_code' => null,
            ];
        }
    };

    app()->instance(DnsResolver::class, $dns);
    app()->instance(HttpsFetcher::class, $http);
    app()->instance(TlsCertificateInspector::class, $tls);

    $target = Target::factory()->create([
        'host' => 'jdih.gresikkab.go.id',
        'path' => '/',
        'is_active' => true,
        'scope_notes' => 'Scope Gresik',
    ]);
    TargetPage::query()->create(['target_id' => $target->id, 'path' => '/peraturan']);
    TargetPage::query()->create(['target_id' => $target->id, 'path' => '/kontak']);

    $this->actingAs($user)
        ->post(route('public-scan-sessions.store'), ['duration_minutes' => 60, 'risk_accepted' => '1'])
        ->assertRedirect();

    $this->actingAs($user)
        ->post(route('targets.scans.public-all', $target))
        ->assertRedirect(route('targets.show', $target));

    $scans = Scan::query()->orderBy('id')->get();
    expect($scans)->toHaveCount(3)
        ->and(AvailabilityCheck::count())->toBe(3)
        ->and(CertificateCheck::count())->toBe(1);

    $cert = CertificateCheck::query()->firstOrFail();
    $runIds = $scans->map(fn (Scan $s) => $s->configuration['unified_run_id'] ?? null)->unique()->values()->all();
    expect($runIds)->toHaveCount(1)
        ->and($cert->unified_run_id)->toBe($runIds[0]);

    Queue::assertPushedOn('scans', RunPublicScan::class);
    Queue::assertPushed(RunPublicScan::class, 3);
    Queue::assertPushedOn('scans', RunCertificateCheck::class);
    Queue::assertPushed(RunCertificateCheck::class, 1);

    foreach ($scans as $scan) {
        (new RunPublicScan($scan->id))->handle(app(PublicScanRunner::class));
    }
    (new RunCertificateCheck($cert->id))->handle(app(CertificateCheckRunner::class));

    expect($tls->calls)->toBe(1)
        ->and($cert->fresh()->classification)->toBe('expiring_soon');

    // Every scan in the batch links explicitly to its own B03 and the shared single B04
    foreach ($scans as $scan) {
        $this->actingAs($user)
            ->get(route('scans.show', $scan))
            ->assertOk()
            ->assertSee('Indikasi judol/SEO spam')
            ->assertSee('Ketersediaan akses')
            ->assertSee('Sertifikat TLS')
            ->assertSee('Mendekati kedaluwarsa')
            ->assertSee('20 hari');
    }
});

test('unified scan handles partial statuses, bounded 2/2 B03 confirmation within max_requests=2, and session expiry mid-queue', function () {
    Sleep::fake();
    Queue::fake();
    $user = bootIsolatedUnifiedScanDb();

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
        /** @var list<array{status: int|null, error: string|null, expireSessionAfter?: bool}> */
        public array $script = [];

        public int $calls = 0;

        public function fetch(HttpsEndpoint $endpoint, string $identity): array
        {
            $this->calls++;
            $next = array_shift($this->script) ?? ['status' => 200, 'error' => null];
            if (($next['expireSessionAfter'] ?? false) === true) {
                PublicScanSession::query()->update(['ends_at' => now()->utc()->subMinute()]);
            }

            return [
                'status' => $next['status'],
                'body' => '',
                'truncated' => false,
                'error' => $next['error'],
                'user_agent' => 'test-ua',
                'location' => null,
                'content_type' => 'text/html',
            ];
        }
    };

    $tls = new class implements TlsCertificateInspector
    {
        public int $calls = 0;

        public function inspect(HttpsEndpoint $endpoint): array
        {
            $this->calls++;

            return [
                'handshake_ok' => false,
                'checked_at' => now()->utc(),
                'valid_from' => null,
                'valid_to' => null,
                'days_remaining' => null,
                'hostname_matches' => false,
                'chain_valid' => null,
                'issuer_cn' => null,
                'subject_cn' => null,
                'san_entries' => [],
                'failure_code' => 'hostname_mismatch',
            ];
        }
    };

    app()->instance(DnsResolver::class, $dns);
    app()->instance(HttpsFetcher::class, $http);
    app()->instance(TlsCertificateInspector::class, $tls);

    $target = Target::factory()->create([
        'host' => 'spbe.gresikkab.go.id',
        'path' => '/',
        'is_active' => true,
        'scope_notes' => 'Scope Gresik',
    ]);
    TargetPage::query()->create(['target_id' => $target->id, 'path' => '/berita']);

    $this->actingAs($user)
        ->post(route('public-scan-sessions.store'), ['duration_minutes' => 60, 'risk_accepted' => '1'])
        ->assertRedirect();

    // Case 1: Timeout #1 + Timeout #2 -> bounded confirmation 2/2 (max 2 GETs total!), unreachable_from_probe + B04 invalid
    $http->script = [
        ['status' => null, 'error' => 'curl_28'],
        ['status' => null, 'error' => 'curl_28'],
    ];
    $this->actingAs($user)->post(route('targets.scans.public', $target), ['path' => '/'])->assertRedirect();
    $scan1 = Scan::query()->latest('id')->firstOrFail();
    $cert1 = CertificateCheck::query()->latest('id')->firstOrFail();

    (new RunPublicScan($scan1->id))->handle(app(PublicScanRunner::class));
    (new RunCertificateCheck($cert1->id))->handle(app(CertificateCheckRunner::class));

    $avail1 = AvailabilityCheck::query()->where('scan_id', $scan1->id)->firstOrFail();
    expect($http->calls)->toBe(2)
        ->and($scan1->fresh()->status)->toBe('failed')
        ->and($avail1->classification)->toBe('unreachable_from_probe')
        ->and($avail1->attempt_count)->toBe(2)
        ->and($avail1->threshold_reached)->toBeTrue()
        ->and($avail1->in_app_notice)->not->toBeNull()
        ->and($cert1->fresh()->classification)->toBe('invalid');

    // Case 2: HTTP 503 -> stops after 1 GET (0 extra B03 GETs), responding_with_error (not down)
    $http->calls = 0;
    $http->script = [['status' => 503, 'error' => null]];
    $this->actingAs($user)->post(route('targets.scans.public', $target), ['path' => '/'])->assertRedirect();
    $scan503 = Scan::query()->latest('id')->firstOrFail();
    $cert503 = CertificateCheck::query()->latest('id')->firstOrFail();
    (new RunPublicScan($scan503->id))->handle(app(PublicScanRunner::class));
    (new RunCertificateCheck($cert503->id))->handle(app(CertificateCheckRunner::class));
    $avail503 = AvailabilityCheck::query()->where('scan_id', $scan503->id)->firstOrFail();
    expect($http->calls)->toBe(1)
        ->and($avail503->classification)->toBe('responding_with_error')
        ->and($avail503->http_status)->toBe(503)
        ->and($avail503->attempt_count)->toBe(1);

    // Case 3: Multi-page dispatch, then session expires mid-queue -> page #1 timeout stops before recheck (inconclusive),
    // page #2 scan + B03 cancelled with 0 DNS/HTTP, and shared B04 cancelled with 0 DNS/TLS!
    $http->calls = 0;
    $tls->calls = 0;
    $this->actingAs($user)->post(route('targets.scans.public-all', $target))->assertRedirect();
    $batchScans = Scan::query()->where('status', 'queued')->orderBy('id')->get();
    $batchCert = CertificateCheck::query()->where('status', 'queued')->latest('id')->firstOrFail();
    expect($batchScans)->toHaveCount(2);

    $http->script = [
        ['status' => null, 'error' => 'curl_28', 'expireSessionAfter' => true],
        ['status' => null, 'error' => 'curl_28'],
    ];

    (new RunPublicScan($batchScans[0]->id))->handle(app(PublicScanRunner::class));
    $dns->calls = 0;
    (new RunPublicScan($batchScans[1]->id))->handle(app(PublicScanRunner::class));
    (new RunCertificateCheck($batchCert->id))->handle(app(CertificateCheckRunner::class));

    $availP1 = AvailabilityCheck::query()->where('scan_id', $batchScans[0]->id)->firstOrFail();
    $availP2 = AvailabilityCheck::query()->where('scan_id', $batchScans[1]->id)->firstOrFail();

    expect($http->calls)->toBe(1)
        ->and($availP1->classification)->toBe('inconclusive')
        ->and($availP1->attempt_count)->toBe(1)
        ->and($availP1->threshold_reached)->toBeFalse()
        ->and($batchScans[1]->fresh()->status)->toBe('cancelled')
        ->and($availP2->status)->toBe('cancelled')
        ->and($availP2->classification)->toBe('inconclusive')
        ->and($batchCert->fresh()->status)->toBe('cancelled')
        ->and($batchCert->fresh()->classification)->toBe('inconclusive')
        ->and($dns->calls)->toBe(0)
        ->and($tls->calls)->toBe(0);
});

test('historical judol-only scans never guess or backfill nearby B03/B04 records by timestamp', function () {
    $user = bootIsolatedUnifiedScanDb();

    $target = Target::factory()->create([
        'host' => 'ppid.gresikkab.go.id',
        'path' => '/',
        'is_active' => true,
        'scope_notes' => 'Scope Gresik',
    ]);

    // Legacy scan without unified_run_id
    $legacyScan = Scan::query()->create([
        'target_id' => $target->id,
        'target_path' => '/',
        'trigger' => 'manual',
        'user_id' => $user->id,
        'status' => 'completed',
        'checker_version' => 'public-transport-1.0.0',
        'configuration' => ['mode' => 'public', 'target_path' => '/', 'target_url' => 'https://ppid.gresikkab.go.id/'],
        'started_at' => now()->utc()->subSeconds(5),
        'finished_at' => now()->utc()->subSeconds(3),
    ]);

    // Separate manual B03 & B04 checks at nearly the same timestamp (scan_id = null, unified_run_id = null)
    AvailabilityCheck::query()->create([
        'target_id' => $target->id,
        'target_path' => '/',
        'target_url' => 'https://ppid.gresikkab.go.id/',
        'trigger' => 'manual',
        'status' => 'completed',
        'classification' => 'responding',
        'http_status' => 200,
        'attempt_count' => 1,
        'max_attempts' => 2,
        'checker_version' => 'availability-1.0.0',
        'finished_at' => now()->utc()->subSeconds(2),
    ]);
    CertificateCheck::query()->create([
        'target_id' => $target->id,
        'host_snapshot' => $target->host,
        'trigger' => 'manual',
        'status' => 'completed',
        'classification' => 'valid',
        'warning_threshold_days' => 30,
        'days_remaining' => 77,
        'hostname_matches' => true,
        'chain_valid' => true,
        'checker_version' => 'tls-cert-1.0.0',
        'checked_at' => now()->utc()->subSeconds(2),
        'finished_at' => now()->utc()->subSeconds(2),
    ]);

    $this->actingAs($user)
        ->get(route('scans.show', $legacyScan))
        ->assertOk()
        ->assertSee('Indikasi judol/SEO spam')
        ->assertSee('Riwayat scan lama (khusus judol/SEO spam)')
        ->assertDontSee('77 hari')
        ->assertDontSee('Bukti HTTP scan dipakai ulang');
});
