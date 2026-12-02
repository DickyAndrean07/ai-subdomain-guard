<?php

use App\Models\Scan;
use App\Models\Target;
use App\Network\DnsResolver;
use App\Network\HttpsEndpoint;
use App\Network\HttpsFetcher;
use App\Network\PublicTransport;
use App\Scanning\PublicDatasetBootstrapper;
use App\Scanning\PublicPilotGate;
use App\Scanning\PublicScanRunner;
use App\Scanning\Reservation\ReservationGate;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Sleep;

afterEach(function (): void {
    if (DB::getDefaultConnection() === 'public_test') {
        DB::disconnect('public_test');
        DB::setDefaultConnection('sqlite');
        DB::purge('public_test');
    }
});

function publicApproval(): array
{
    return ['hosts' => ['one.test', 'two.test', 'three.test', 'four.test', 'five.test'],
        'reference' => 'synthetic permission only', 'starts_at' => gmdate('Y-m-d\TH:i:s\Z', time() - 60),
        'ends_at' => gmdate('Y-m-d\TH:i:s\Z', time() + 600), 'method' => 'GET', 'path' => '/', 'port' => 443,
        'redirects' => false, 'private_evidence' => true, 'concurrency' => 1, 'max_requests' => 2, 'delay_seconds' => 2];
}

function preparePublicScan(): Scan
{
    config()->set([
        'scanning.dataset' => 'public',
        'scanning.reservations_enabled' => true,
        'public-network.enabled' => true,
        'public-network.transport_verified' => true,
        'public-network.approval' => publicApproval(),
        'database.connections.public_test' => [
            'driver' => 'sqlite',
            'url' => '',
            'database' => ':memory:',
            'prefix' => '',
            'foreign_key_constraints' => true,
        ],
    ]);

    // Explicitly initialize a brand-new isolated in-memory public database BEFORE migrations.
    DB::purge('public_test');
    DB::setDefaultConnection('public_test');
    app(PublicDatasetBootstrapper::class)->initializeInMemoryForTesting('public_test');
    Artisan::call('migrate', [
        '--database' => 'public_test',
        '--force' => true,
        '--no-interaction' => true,
    ]);

    app()->instance(ReservationGate::class, new ReservationGate(1, 1, 0));

    return Scan::factory()->create(['target_id' => Target::factory()->create(['host' => 'one.test', 'is_active' => true]),
        'status' => 'running', 'configuration' => ['mode' => 'public']]);
}

function publicDoubles(?Closure $resolve = null, int $status = 200): array
{
    $dns = new class($resolve) implements DnsResolver
    {
        public int $calls = 0;

        public function __construct(private ?Closure $resolve) {}

        public function resolve(string $host): array
        {
            $this->calls++;

            return $this->resolve ? ($this->resolve)($host) : ['8.8.8.8', '2606:4700:4700::1111'];
        }
    };
    $http = new class($status) implements HttpsFetcher
    {
        public array $requests = [];

        public function __construct(private int $status) {}

        public function fetch(HttpsEndpoint $endpoint, string $identity): array
        {
            $this->requests[] = [$endpoint, $identity];

            return ['status' => $this->status, 'body' => '<html><body>fixture</body></html>',
                'truncated' => false, 'error' => null, 'user_agent' => 'test', 'location' => null,
                'content_type' => 'text/html; charset=utf-8'];
        }
    };
    app()->instance(DnsResolver::class, $dns);
    app()->instance(HttpsFetcher::class, $http);

    return [$dns, $http];
}

test('public grant is denied before DNS and cannot reuse fixture scans', function () {
    [$dns, $http] = publicDoubles();
    $scan = Scan::factory()->create(['configuration' => ['mode' => 'fixture']]);
    expect(fn () => app(PublicTransport::class)->fetch($scan, 'regular_user'))->toThrow(DomainException::class)
        ->and($dns->calls)->toBe(0)->and($http->requests)->toBe([]);
});

test('fresh DNS is checked for every identity and unsafe mixed answers never reach the transport', function () {
    $scan = preparePublicScan();
    [$dns, $http] = publicDoubles();
    app(PublicTransport::class)->fetch($scan, 'regular_user');
    app(PublicTransport::class)->fetch($scan, 'bot_simulated');
    expect($dns->calls)->toBe(2)->and($http->requests)->toHaveCount(2)
        ->and($http->requests[0][0]->ip)->toBe('8.8.8.8')->and($http->requests[0][0]->url())->toBe('https://one.test/');
    expect(DB::table('public_request_attempts')->where('scan_id', $scan->id)->pluck('pinned_ip')->all())->toBe(['8.8.8.8', '8.8.8.8']);
    expect(fn () => app(PublicTransport::class)->fetch($scan, 'regular_user'))->toThrow(DomainException::class);
    expect($http->requests)->toHaveCount(2);
});

test('unsafe IPv6 DNS blocks a safe IPv4 answer and keeps the attempt terminal', function () {
    $scan = preparePublicScan();
    [$dns, $http] = publicDoubles(fn () => ['8.8.8.8', '::1']);
    expect(fn () => app(PublicTransport::class)->fetch($scan, 'regular_user'))->toThrow(DomainException::class)
        ->and($http->requests)->toBe([]);
    expect(fn () => app(PublicTransport::class)->fetch($scan, 'bot_simulated'))->toThrow(DomainException::class);
    expect($dns->calls)->toBe(1);
});

test('deactivation during DNS is rechecked before connecting', function () {
    $scan = preparePublicScan();
    [$dns, $http] = publicDoubles(function () use ($scan) {
        Target::whereKey($scan->target_id)->update(['is_active' => false]);

        return ['8.8.8.8'];
    });
    expect(fn () => app(PublicTransport::class)->fetch($scan, 'regular_user'))->toThrow(DomainException::class)
        ->and($http->requests)->toBe([]);
});

test('an inactive target is rejected even before DNS', function () {
    $scan = preparePublicScan();
    Target::whereKey($scan->target_id)->update(['is_active' => false]);
    [$dns, $http] = publicDoubles();
    expect(fn () => app(PublicTransport::class)->fetch($scan, 'regular_user'))->toThrow(DomainException::class)
        ->and($dns->calls)->toBe(0);
});

test('block and rate limit stop the second identity without retries', function (int $status) {
    $scan = preparePublicScan();
    [$dns, $http] = publicDoubles(status: $status);
    app(PublicTransport::class)->fetch($scan, 'regular_user');
    expect(fn () => app(PublicTransport::class)->fetch($scan, 'bot_simulated'))->toThrow(DomainException::class)
        ->and($dns->calls)->toBe(1)->and($http->requests)->toHaveCount(1);
})->with([302, 403, 429, 500]);

test('malformed revoked expired and broadened pilot permissions remain closed', function (array $change) {
    config()->set(['public-network.enabled' => true, 'public-network.transport_verified' => true,
        'scanning.reservations_enabled' => true, 'public-network.approval' => publicApproval()]);
    expect(app(PublicPilotGate::class)->issues())->toBe([]);
    config()->set('public-network.approval', array_replace(publicApproval(), $change));
    expect(app(PublicPilotGate::class)->issues())->not->toBe([]);
})->with([
    [['hosts' => ['one.test']]], [['hosts' => ['one.test', 'one.test', 'three.test', 'four.test', 'five.test']]],
    [['method' => 'POST']], [['path' => '/admin']], [['redirects' => true]],
    [['delay_seconds' => 1]], [['private_evidence' => false]], [['reference' => '']],
    [['ends_at' => '2020-01-01T00:00:00Z']], [['starts_at' => '2100-01-01T00:00:00Z']],
]);

test('dataset marker cannot be updated or removed through normal writes', function () {
    expect(fn () => DB::table('scan_dataset')->update(['mode' => 'public']))->toThrow(QueryException::class)
        ->and(fn () => DB::table('scan_dataset')->delete())->toThrow(QueryException::class);
});

test('public runner persists two observations through the shared evidence and analysis services', function () {
    Sleep::fake();
    $old = preparePublicScan();
    $old->update(['status' => 'completed']);
    [$dns, $http] = publicDoubles();
    $scan = app(PublicScanRunner::class)->run($old->target);
    expect($scan->fresh()->status)->toBe('completed')
        ->and($scan->observations()->count())->toBe(2)
        ->and($scan->configuration['mode'])->toBe('public')
        ->and($scan->observations()->pluck('analysis_status')->all())->toBe(['no_signal', 'no_signal'])
        ->and($http->requests)->toHaveCount(2);
});

test('public command and runner remain closed without O-02 and do not create scans', function () {
    $target = Target::factory()->create(['is_active' => true]);
    [$dns, $http] = publicDoubles();
    $this->artisan('scan:public', ['target' => $target->id])->assertFailed();
    expect(Scan::count())->toBe(0)->and($dns->calls)->toBe(0)->and($http->requests)->toBe([]);
});

test('public runner stops on 429 and preserves a network observation without a safe verdict', function () {
    $old = preparePublicScan();
    $old->update(['status' => 'completed']);
    [$dns, $http] = publicDoubles(status: 429);
    $scan = app(PublicScanRunner::class)->run($old->target);
    expect($scan->fresh()->status)->toBe('partial')
        ->and($scan->observations()->count())->toBe(1)
        ->and($scan->observations()->first()->analysis_status)->toBe('inconclusive')
        ->and($http->requests)->toHaveCount(1);
});
