<?php

use App\Jobs\RunPublicScan;
use App\Models\Observation;
use App\Models\PublicScanSession;
use App\Models\Scan;
use App\Models\Target;
use App\Models\TargetPage;
use App\Models\User;
use App\Network\DnsResolver;
use App\Network\HttpsEndpoint;
use App\Network\HttpsFetcher;
use App\Scanning\PublicDatasetBootstrapper;
use App\Scanning\PublicScanRunner;
use App\Scanning\Reservation\ReservationGate;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Sleep;

afterEach(function (): void {
    if (DB::getDefaultConnection() === 'target_pages_test') {
        DB::disconnect('target_pages_test');
        DB::setDefaultConnection('sqlite');
        DB::purge('target_pages_test');
    }
});

function bootIsolatedTargetPagesPublicDb(): User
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
        'database.connections.target_pages_test' => [
            'driver' => 'sqlite',
            'url' => '',
            'database' => ':memory:',
            'prefix' => '',
            'foreign_key_constraints' => true,
        ],
    ]);

    DB::purge('target_pages_test');
    DB::setDefaultConnection('target_pages_test');
    app(PublicDatasetBootstrapper::class)->initializeInMemoryForTesting('target_pages_test');
    Artisan::call('migrate', [
        '--database' => 'target_pages_test',
        '--force' => true,
        '--no-interaction' => true,
    ]);

    app()->instance(ReservationGate::class, new ReservationGate(1, 1, 0));

    return User::factory()->create();
}

/**
 * @return array{0: object, 1: object}
 */
function bindTargetPagesDoubles(): array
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
                'body' => '<html><head><title>Halaman '.$endpoint->path.'</title></head><body><p>Konten publik '.$endpoint->path.'</p></body></html>',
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

test('target list renders horizontal cards with label as primary title, hostname fallback, and real page count', function () {
    $user = bootIsolatedTargetPagesPublicDb();

    $labeled = Target::factory()->create([
        'host' => 'mpp.gresikkab.go.id',
        'path' => '/layanan',
        'label' => 'Mal Pelayanan Publik Gresik',
        'is_active' => true,
        'scope_notes' => 'Scope Gresik',
    ]);
    TargetPage::query()->create(['target_id' => $labeled->id, 'path' => '/kontak', 'label' => 'Kontak']);
    TargetPage::query()->create(['target_id' => $labeled->id, 'path' => '/faq', 'label' => 'FAQ']);

    $unlabeled = Target::factory()->create([
        'host' => 'ppid.gresikkab.go.id',
        'path' => '/',
        'label' => '   ',
        'is_active' => false,
        'scope_notes' => null,
    ]);

    $response = $this->actingAs($user)->get(route('targets.index'))->assertOk();
    $html = (string) $response->getContent();

    expect($html)
        ->toContain('registry-card')
        ->toContain('<strong class="registry-title">Mal Pelayanan Publik Gresik</strong>')
        ->toContain('mpp.gresikkab.go.id')
        ->not->toContain('registry-cat-badge')
        ->not->toContain('registry-pages')
        ->toContain('3 halaman terdaftar')
        ->toContain('<strong class="registry-title">ppid.gresikkab.go.id</strong>')
        ->toContain('1 halaman terdaftar');
});

test('operator can add and delete same-host additional pages while rejecting unsafe or duplicate paths and preserving history', function () {
    $user = bootIsolatedTargetPagesPublicDb();
    $target = Target::factory()->create([
        'host' => 'mpp.gresikkab.go.id',
        'path' => '/layanan',
        'label' => 'MPP Gresik',
        'is_active' => true,
        'scope_notes' => 'Scope Gresik',
    ]);

    // Add by path and by full same-host HTTPS URL
    $this->actingAs($user)
        ->post(route('targets.pages.store', $target), ['path' => '/kontak', 'label' => 'Kontak MPP'])
        ->assertRedirect(route('targets.show', $target));

    $this->actingAs($user)
        ->post(route('targets.pages.store', $target), ['path' => 'https://mpp.gresikkab.go.id/faq', 'label' => 'FAQ'])
        ->assertRedirect(route('targets.show', $target));

    expect($target->pages()->pluck('path')->all())->toBe(['/kontak', '/faq']);

    // Reject duplicate primary path, duplicate extra path, cross-host, http, query, traversal
    foreach ([
        '/layanan',
        '/kontak',
        'https://jdih.gresikkab.go.id/beranda',
        'http://mpp.gresikkab.go.id/berita',
        'https://mpp.gresikkab.go.id:8443/berita',
        '/berita?page=1',
        '/berita#top',
        '/../secret',
        '//evil',
        'tanpa-slash',
    ] as $badPath) {
        $this->actingAs($user)
            ->post(route('targets.pages.store', $target), ['path' => $badPath])
            ->assertSessionHasErrors('page_path');
    }

    expect($target->pages()->count())->toBe(2);

    // Seed historical scan on /kontak, then delete /kontak page -> scan history must remain intact
    $page = $target->pages()->where('path', '/kontak')->firstOrFail();
    $oldScan = Scan::query()->create([
        'target_id' => $target->id,
        'target_path' => '/kontak',
        'trigger' => 'manual',
        'status' => 'completed',
        'configuration' => ['mode' => 'public', 'target_path' => '/kontak', 'target_url' => 'https://mpp.gresikkab.go.id/kontak'],
    ]);
    Observation::query()->create([
        'scan_id' => $oldScan->id,
        'identity' => 'regular_user',
        'requested_url' => 'https://mpp.gresikkab.go.id/kontak',
        'request_time' => now()->utc(),
        'response_status' => 200,
    ]);

    $this->actingAs($user)
        ->delete(route('targets.pages.destroy', [$target, $page]))
        ->assertRedirect(route('targets.show', $target));

    expect($target->pages()->count())->toBe(1)
        ->and(Scan::query()->whereKey($oldScan->id)->exists())->toBeTrue()
        ->and($oldScan->observations()->count())->toBe(1);
});

test('Scan halaman ini scans only the selected page and Scan semua halaman terdaftar queues separate scans per page with per-page progress', function () {
    Sleep::fake();
    Queue::fake();
    $user = bootIsolatedTargetPagesPublicDb();
    [$dns, $http] = bindTargetPagesDoubles();

    $target = Target::factory()->create([
        'host' => 'mpp.gresikkab.go.id',
        'path' => '/layanan',
        'label' => 'MPP Gresik',
        'is_active' => true,
        'scope_notes' => 'Scope Gresik',
    ]);
    TargetPage::query()->create(['target_id' => $target->id, 'path' => '/kontak', 'label' => 'Kontak']);
    TargetPage::query()->create(['target_id' => $target->id, 'path' => '/faq', 'label' => 'FAQ']);

    // Historical scan on / stays untouched
    $oldRootScan = Scan::query()->create([
        'target_id' => $target->id,
        'target_path' => '/',
        'trigger' => 'manual',
        'status' => 'partial',
        'configuration' => ['mode' => 'public', 'target_path' => '/', 'target_url' => 'https://mpp.gresikkab.go.id/'],
    ]);

    $this->actingAs($user)
        ->post(route('public-scan-sessions.store'), ['duration_minutes' => 60, 'risk_accepted' => '1'])
        ->assertRedirect();

    // Detail page shows both actions + count of registered pages
    $this->actingAs($user)
        ->get(route('targets.show', $target))
        ->assertOk()
        ->assertSee('3 halaman')
        ->assertSee('Scan halaman ini')
        ->assertSee('Scan semua halaman terdaftar');

    // Unregistered arbitrary path rejected
    $this->actingAs($user)
        ->post(route('targets.scans.public', $target), ['path' => '/tidak-terdaftar'])
        ->assertSessionHasErrors('scan');
    expect(Scan::count())->toBe(1);

    // 1. "Scan halaman ini" on /kontak
    $this->actingAs($user)
        ->post(route('targets.scans.public', $target), ['path' => '/kontak'])
        ->assertRedirect(route('targets.show', $target));

    $kontakScan = Scan::query()->where('target_path', '/kontak')->firstOrFail();
    expect($kontakScan->status)->toBe('queued')
        ->and($kontakScan->configuration['target_url'])->toBe('https://mpp.gresikkab.go.id/kontak');
    Queue::assertPushedOn('scans', RunPublicScan::class, fn (RunPublicScan $job): bool => $job->scanId === $kontakScan->id);

    // Double-click same page /kontak rejected
    $this->actingAs($user)
        ->post(route('targets.scans.public', $target), ['path' => '/kontak'])
        ->assertSessionHasErrors('scan');

    // Run /kontak scan -> fetches ONLY /kontak
    (new RunPublicScan($kontakScan->id))->handle(app(PublicScanRunner::class));
    expect($kontakScan->fresh()->status)->toBe('completed')
        ->and($http->requests)->toBe([
            ['url' => 'https://mpp.gresikkab.go.id/kontak', 'path' => '/kontak', 'identity' => 'regular_user'],
            ['url' => 'https://mpp.gresikkab.go.id/kontak', 'path' => '/kontak', 'identity' => 'bot_simulated'],
        ]);

    // 2. "Scan semua halaman terdaftar" queues 3 separate scans (/layanan, /kontak, /faq)
    $http->requests = [];
    $this->actingAs($user)
        ->post(route('targets.scans.public-all', $target))
        ->assertRedirect(route('targets.show', $target));

    $batchScans = Scan::query()->where('status', 'queued')->orderBy('id')->get();
    expect($batchScans)->toHaveCount(3)
        ->and($batchScans->pluck('target_path')->all())->toBe(['/layanan', '/kontak', '/faq']);

    // Double-click "Scan semua halaman terdaftar" while all 3 queued -> rejected without duplicates
    $this->actingAs($user)
        ->post(route('targets.scans.public-all', $target))
        ->assertSessionHasErrors('scan');
    expect(Scan::query()->where('status', 'queued')->count())->toBe(3);

    // Run first two queued scans, then revoke session before 3rd -> 3rd cancels with 0 DNS/HTTP!
    (new RunPublicScan($batchScans[0]->id))->handle(app(PublicScanRunner::class));
    (new RunPublicScan($batchScans[1]->id))->handle(app(PublicScanRunner::class));

    $session = PublicScanSession::query()->firstOrFail();
    $this->actingAs($user)->post(route('public-scan-sessions.revoke', $session))->assertRedirect();

    (new RunPublicScan($batchScans[2]->id))->handle(app(PublicScanRunner::class));

    expect($batchScans[0]->fresh()->status)->toBe('completed')
        ->and($batchScans[1]->fresh()->status)->toBe('completed')
        ->and($batchScans[2]->fresh()->status)->toBe('cancelled')
        ->and($oldRootScan->fresh()->target_path)->toBe('/')
        ->and($http->requests)->toBe([
            ['url' => 'https://mpp.gresikkab.go.id/layanan', 'path' => '/layanan', 'identity' => 'regular_user'],
            ['url' => 'https://mpp.gresikkab.go.id/layanan', 'path' => '/layanan', 'identity' => 'bot_simulated'],
            ['url' => 'https://mpp.gresikkab.go.id/kontak', 'path' => '/kontak', 'identity' => 'regular_user'],
            ['url' => 'https://mpp.gresikkab.go.id/kontak', 'path' => '/kontak', 'identity' => 'bot_simulated'],
        ]);
});

test('multi-page actions enforce auth, CSRF, and stay hidden and blocked on fixture dataset', function () {
    $user = User::factory()->create();
    $target = Target::factory()->create(['host' => 'mpp.gresikkab.go.id', 'path' => '/layanan', 'is_active' => true, 'scope_notes' => 'Fixture']);
    TargetPage::query()->create(['target_id' => $target->id, 'path' => '/kontak']);

    // Fixture dataset hides both public scan buttons and rejects public-all endpoint
    $this->actingAs($user)
        ->get(route('targets.show', $target))
        ->assertOk()
        ->assertSee('Antrekan scan fixture')
        ->assertDontSee('Scan halaman ini')
        ->assertDontSee('Scan semua halaman terdaftar');

    $this->actingAs($user)
        ->post(route('targets.scans.public-all', $target))
        ->assertSessionHasErrors('scan');
    expect(Scan::count())->toBe(0);

    // CSRF enforced on page store & public-all
    $this->app->bind(PreventRequestForgery::class, fn ($app) => new class($app, $app['encrypter']) extends PreventRequestForgery
    {
        protected function runningUnitTests()
        {
            return false;
        }
    });
    $this->actingAs($user)
        ->post(route('targets.pages.store', $target), ['path' => '/faq'])
        ->assertStatus(419);
    $this->actingAs($user)
        ->post(route('targets.scans.public-all', $target))
        ->assertStatus(419);
});
