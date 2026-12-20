<?php

declare(strict_types=1);

use App\Models\Observation;
use App\Models\Scan;
use App\Models\Target;
use App\Models\User;
use App\Network\DnsAnswerResolver;
use App\Network\DnsResolver;
use App\Network\HttpsEndpoint;
use App\Network\HttpsFetcher;
use App\Network\ObservationWriter;
use App\Network\PinnedHttpsTransport;
use App\Network\PublicIpPolicy;
use App\Network\PublicTransport;
use App\Network\SameHostRedirectSuggestion;
use App\Scanning\PublicDatasetBootstrapper;
use App\Scanning\PublicPilotGate;
use App\Scanning\Reservation\RequestMutex;
use App\Scanning\Reservation\ReservationGate;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Sleep;
use Tests\Support\TlsFixture;

uses(RefreshDatabase::class);

test('SEC-01: PublicIpPolicy rejects all IPv4 private, loopback, CGNAT, multicast, reserved, and cloud metadata ranges', function (string $ip) {
    $policy = new PublicIpPolicy;
    expect($policy->allows($ip))->toBeFalse();
    expect(fn () => $policy->validateAll([$ip]))->toThrow(DomainException::class);
})->with([
    'ipv4_loopback' => '127.0.0.1',
    'ipv4_rfc1918_10' => '10.0.0.1',
    'ipv4_rfc1918_172' => '172.16.0.1',
    'ipv4_rfc1918_192' => '192.168.1.1',
    'ipv4_cgnat' => '100.64.0.1',
    'ipv4_link_local_aws_gcp_metadata' => '169.254.169.254',
    'ipv4_azure_wireserver_metadata' => '168.63.129.16',
    'ipv4_this_network' => '0.0.0.0',
    'ipv4_multicast' => '224.0.0.1',
    'ipv4_documentation' => '203.0.113.10',
]);

test('SEC-02: PublicIpPolicy rejects IPv6 loopback, ULA private, link-local, documentation, and IPv4-mapped IPv6 addresses', function (string $ip) {
    $policy = new PublicIpPolicy;
    expect($policy->allows($ip))->toBeFalse();
    expect(fn () => $policy->validateAll([$ip]))->toThrow(DomainException::class);
})->with([
    'ipv6_loopback' => '::1',
    'ipv6_ula_fc00' => 'fc00::1',
    'ipv6_ula_fd00' => 'fd12:3456:789a::1',
    'ipv6_link_local' => 'fe80::1',
    'ipv6_ipv4_mapped_loopback' => '::ffff:127.0.0.1',
    'ipv6_ipv4_mapped_private' => '::ffff:10.0.0.1',
    'ipv6_ipv4_mapped_metadata' => '::ffff:169.254.169.254',
    'ipv6_documentation' => '2001:db8::1',
    'ipv6_6to4' => '2002:7f00:0001::1',
]);

test('SEC-03: DnsAnswerResolver rejects CNAME chains to private IPs, CNAME loops, and mixed public/private DNS answers', function () {
    // CNAME -> private IP
    $cnamePrivate = new DnsAnswerResolver(static fn (string $host): array => match ($host) {
        'portal.gresikkab.go.id' => [['type' => 'CNAME', 'target' => 'internal.corp.local']],
        'internal.corp.local' => [['type' => 'A', 'ip' => '10.10.10.5']],
        default => [],
    });
    expect(fn () => $cnamePrivate->resolve('portal.gresikkab.go.id'))->toThrow(DomainException::class);

    // CNAME loop exceeding hop limit
    $cnameLoop = new DnsAnswerResolver(static fn (string $host): array => match ($host) {
        'a.example.go.id' => [['type' => 'CNAME', 'target' => 'b.example.go.id']],
        'b.example.go.id' => [['type' => 'CNAME', 'target' => 'a.example.go.id']],
        default => [],
    });
    expect(fn () => $cnameLoop->resolve('a.example.go.id'))->toThrow(DomainException::class);

    // Mixed public + private A records in one answer
    $mixedV4 = new DnsAnswerResolver(static fn (): array => [
        ['type' => 'A', 'ip' => '93.184.216.34'],
        ['type' => 'A', 'ip' => '127.0.0.1'],
    ]);
    expect(fn () => $mixedV4->resolve('portal.gresikkab.go.id'))->toThrow(DomainException::class);

    // Mixed public IPv4 + private IPv6
    $mixedDualStack = new DnsAnswerResolver(static fn (): array => [
        ['type' => 'A', 'ip' => '93.184.216.34'],
        ['type' => 'AAAA', 'ipv6' => 'fc00::1'],
    ]);
    expect(fn () => $mixedDualStack->resolve('portal.gresikkab.go.id'))->toThrow(DomainException::class);
});

test('SEC-04: DNS rebinding TOCTOU simulation pins validated IP on first request and blocks rebound private IP on second request', function () {
    config()->set([
        'scanning.dataset' => 'public',
        'scanning.reservations_enabled' => true,
        'public-network.enabled' => true,
        'public-network.transport_verified' => true,
        'public-network.approval' => [
            'hosts' => ['rebind.test', 'two.test', 'three.test', 'four.test', 'five.test'],
            'reference' => 'synthetic permission only',
            'starts_at' => gmdate('Y-m-d\TH:i:s\Z', time() - 60),
            'ends_at' => gmdate('Y-m-d\TH:i:s\Z', time() + 600),
            'method' => 'GET',
            'path' => '/',
            'port' => 443,
            'redirects' => false,
            'private_evidence' => true,
            'concurrency' => 1,
            'max_requests' => 2,
            'delay_seconds' => 2,
        ],
        'database.connections.public_rebind_test' => [
            'driver' => 'sqlite',
            'url' => '',
            'database' => ':memory:',
            'prefix' => '',
            'foreign_key_constraints' => true,
        ],
    ]);

    $mutexPath = storage_path('framework/testing/rebind-mutex-'.uniqid().'.lock');
    DB::purge('public_rebind_test');
    DB::setDefaultConnection('public_rebind_test');

    try {
        app(PublicDatasetBootstrapper::class)->initializeInMemoryForTesting('public_rebind_test');
        Artisan::call('migrate', [
            '--database' => 'public_rebind_test',
            '--force' => true,
            '--no-interaction' => true,
        ]);

        app()->instance(ReservationGate::class, new ReservationGate(1, 1, 0));

        $target = Target::factory()->create(['host' => 'rebind.test', 'is_active' => true]);
        $scan = Scan::factory()->create([
            'target_id' => $target->id,
            'target_path' => '/',
            'status' => 'running',
            'trigger' => 'manual',
            'configuration' => ['mode' => 'public', 'target_path' => '/'],
        ]);

        // Simulated TTL=0 adversarial DNS responder: returns public IP on call #1, private IP 127.0.0.1 on call #2.
        $lookupCount = 0;
        $rebindDns = new class($lookupCount) implements DnsResolver
        {
            public function __construct(private int &$count) {}

            public function resolve(string $host): array
            {
                $this->count++;

                return $this->count === 1 ? ['93.184.216.34'] : ['127.0.0.1'];
            }
        };

        $capturedEndpoints = [];
        $fakeTransport = new class($capturedEndpoints) implements HttpsFetcher
        {
            /** @param list<HttpsEndpoint> $captured */
            public function __construct(private array &$captured) {}

            public function fetch(HttpsEndpoint $endpoint, string $identity): array
            {
                $this->captured[] = $endpoint;

                return [
                    'status' => 200,
                    'body' => '<!doctype html><html><head><title>OK</title></head><body>Layanan normal.</body></html>',
                    'truncated' => false,
                    'error' => null,
                    'user_agent' => PinnedHttpsTransport::USER_AGENTS[$identity],
                    'location' => null,
                    'content_type' => 'text/html; charset=utf-8',
                    'raw_content_type' => 'text/html; charset=utf-8',
                ];
            }
        };

        Sleep::fake();
        $publicTransport = new PublicTransport(
            app(PublicPilotGate::class),
            $rebindDns,
            $fakeTransport,
            new RequestMutex($mutexPath, 2),
            app(ReservationGate::class),
        );

        // Call #1 (regular_user): resolves once -> pins 93.184.216.34
        $res1 = $publicTransport->fetch($scan, 'regular_user');
        expect($res1['status'])->toBe(200)
            ->and($lookupCount)->toBe(1)
            ->and($capturedEndpoints)->toHaveCount(1)
            ->and($capturedEndpoints[0]->ip)->toBe('93.184.216.34');

        // Verify PinnedHttpsTransport options lock CURLOPT_RESOLVE to that exact IP and disable proxy/redirects
        $curlOptions = (new PinnedHttpsTransport)->options($capturedEndpoints[0], 'regular_user');
        expect($curlOptions[CURLOPT_RESOLVE])->toBe(['rebind.test:443:93.184.216.34'])
            ->and($curlOptions[CURLOPT_FOLLOWLOCATION])->toBeFalse()
            ->and($curlOptions[CURLOPT_MAXREDIRS])->toBe(0)
            ->and($curlOptions[CURLOPT_PROXY])->toBe('')
            ->and($curlOptions[CURLOPT_NOPROXY])->toBe('*')
            ->and($curlOptions[CURLOPT_PROTOCOLS])->toBe(CURLPROTO_HTTPS)
            ->and($curlOptions[CURLOPT_SSL_VERIFYPEER])->toBeTrue()
            ->and($curlOptions[CURLOPT_SSL_VERIFYHOST])->toBe(2);

        // Clear mutex cooldown between simulated requests so call #2 reaches fresh DNS validation.
        @unlink($mutexPath);

        // Call #2 (bot_simulated): fresh DNS lookup returns rebound 127.0.0.1 -> MUST throw BEFORE transport fetch
        expect(fn () => $publicTransport->fetch($scan, 'bot_simulated'))
            ->toThrow(DomainException::class, 'DNS berisi alamat yang dilarang.');

        // Transport was NEVER invoked a second time
        expect($lookupCount)->toBe(2)
            ->and($capturedEndpoints)->toHaveCount(1);
    } finally {
        DB::disconnect('public_rebind_test');
        DB::setDefaultConnection('sqlite');
        DB::purge('public_rebind_test');
        @unlink($mutexPath);
    }
});

test('SEC-05: Redirects to private IP and external domain are rejected by SameHostRedirectSuggestion while same-host path is safely suggested', function () {
    $advisor = new SameHostRedirectSuggestion;
    $target = Target::factory()->create(['host' => 'portal.gresikkab.go.id', 'path' => '/', 'is_active' => true]);

    $makeScan = static function (string $location) use ($target): Scan {
        $scan = Scan::factory()->create(['target_id' => $target->id, 'status' => 'partial']);
        Observation::factory()->create([
            'scan_id' => $scan->id,
            'identity' => 'regular_user',
            'requested_url' => 'https://portal.gresikkab.go.id/',
            'response_status' => 302,
            'redirect_location' => $location,
            'error_type' => null,
        ]);

        return $scan;
    };

    $privateRedirect = $advisor->suggest($target, $makeScan('https://127.0.0.1/admin'));
    $externalRedirect = $advisor->suggest($target, $makeScan('https://evil-slot.example/promo'));
    $sameHostRedirect = $advisor->suggest($target, $makeScan('https://portal.gresikkab.go.id/beranda'));

    expect($privateRedirect)->toBeNull()
        ->and($externalRedirect)->toBeNull()
        ->and($sameHostRedirect)->not->toBeNull()
        ->and($sameHostRedirect['path'])->toBe('/beranda');
});

test('SEC-06: Real HTTPS socket enforces header size limit (> 64 KiB) cleanly without hanging', function () {
    $bigHeader = str_repeat('X-Pad: '.str_repeat('A', 4000)."\r\n", 20); // > 80 KiB headers
    $fixture = new TlsFixture(response: "HTTP/1.1 200 OK\r\n{$bigHeader}Content-Length: 2\r\nConnection: close\r\n\r\nOK");

    try {
        $endpoint = HttpsEndpoint::loopbackFixture('approved.test', '127.0.0.1', $fixture->port, $fixture->caFile);
        $result = (new PinnedHttpsTransport)->fetch($endpoint, 'regular_user');
        expect($result['error'])->toBe('header_limit');
    } finally {
        $fixture->close();
    }
});

test('SEC-07: XXE entity declarations are rejected by ObservationWriter and XSS payloads are neutralized and escaped', function () {
    $target = Target::factory()->create(['is_active' => true]);
    $scan = Scan::factory()->create(['target_id' => $target->id, 'status' => 'completed']);

    $xxeBody = '<!DOCTYPE foo [ <!ENTITY xxe SYSTEM "file:///etc/passwd"> ]><html><head><title>&xxe;</title></head><body>&xxe;</body></html>';
    $xxeObs = app(ObservationWriter::class)->write($scan, 'regular_user', 'https://example.test/', [
        'status' => 200,
        'body' => $xxeBody,
        'truncated' => false,
        'error' => null,
        'user_agent' => 'test-ua',
        'location' => null,
        'content_type' => 'text/html; charset=utf-8',
        'raw_content_type' => 'text/html; charset=utf-8',
    ], now()->utc(), hrtime(true));

    expect($xxeObs->parse_skip_reason)->toBe('unsafe_doctype_or_entity')
        ->and($xxeObs->html_title)->toBeNull()
        ->and($xxeObs->selected_text_snippet)->toBeNull();

    $xssBody = '<!doctype html><html><head><title><script>alert("t")</script>Portal</title></head><body><script>alert("xss")</script><img src=x onerror=alert(1)><p>Halo &lt;b&gt;Aman&lt;/b&gt;</p></body></html>';
    $xssObs = app(ObservationWriter::class)->write($scan, 'bot_simulated', 'https://example.test/', [
        'status' => 200,
        'body' => $xssBody,
        'truncated' => false,
        'error' => null,
        'user_agent' => 'test-ua',
        'location' => null,
        'content_type' => 'text/html; charset=utf-8',
        'raw_content_type' => 'text/html; charset=utf-8',
    ], now()->utc(), hrtime(true));

    expect($xssObs->selected_text_snippet)->not->toContain('<script>')
        ->and($xssObs->selected_text_snippet)->not->toContain('onerror=');

    // Verify rendered evidence page escapes stored text (never renders raw script)
    $operator = User::factory()->create();
    $response = $this->actingAs($operator)->get(route('scans.show', $scan));
    $response->assertOk();
    expect($response->getContent())->not->toContain('<script>alert(');
});
