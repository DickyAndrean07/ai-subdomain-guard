<?php

use App\Network\HttpsEndpoint;
use App\Network\PinnedHttpsTransport;
use App\Network\TargetEntryPolicy;

test('TargetEntryPolicy parses bare hosts and valid full HTTPS URLs into separate host and path', function (string $input, string $expectedHost, string $expectedPath) {
    $parsed = (new TargetEntryPolicy)->parseTargetInput($input);

    expect($parsed)->toBe([
        'host' => $expectedHost,
        'path' => $expectedPath,
    ]);
})->with([
    'bare host' => ['mpp.gresikkab.go.id', 'mpp.gresikkab.go.id', '/'],
    'bare host uppercase with spaces' => ['  MPP.Gresikkab.Go.ID  ', 'mpp.gresikkab.go.id', '/'],
    'https root no slash' => ['https://mpp.gresikkab.go.id', 'mpp.gresikkab.go.id', '/'],
    'https root with slash' => ['https://mpp.gresikkab.go.id/', 'mpp.gresikkab.go.id', '/'],
    'https single segment' => ['https://mpp.gresikkab.go.id/layanan', 'mpp.gresikkab.go.id', '/layanan'],
    'https nested trailing slash' => ['HTTPS://MPP.gresikkab.go.id/layanan/portal/', 'mpp.gresikkab.go.id', '/layanan/portal/'],
    'https file segment' => ['https://mpp.gresikkab.go.id/v2/daftar-layanan_1.html', 'mpp.gresikkab.go.id', '/v2/daftar-layanan_1.html'],
]);

test('TargetEntryPolicy rejects unsafe schemes, ports, credentials, query, fragment, and ambiguous paths', function (string $input) {
    expect(fn () => (new TargetEntryPolicy)->parseTargetInput($input))
        ->toThrow(DomainException::class);
})->with([
    'http scheme' => ['http://mpp.gresikkab.go.id/layanan'],
    'http root' => ['http://mpp.gresikkab.go.id'],
    'ftp scheme' => ['ftp://mpp.gresikkab.go.id/layanan'],
    'javascript scheme' => ['javascript:alert(1)'],
    'explicit port 443' => ['https://mpp.gresikkab.go.id:443/layanan'],
    'explicit port 8443' => ['https://mpp.gresikkab.go.id:8443/layanan'],
    'host with port' => ['mpp.gresikkab.go.id:443'],
    'credentials user pass' => ['https://user:pass@mpp.gresikkab.go.id/layanan'],
    'credentials user only' => ['https://user@mpp.gresikkab.go.id/'],
    'query string' => ['https://mpp.gresikkab.go.id/layanan?page=1'],
    'root query string' => ['https://mpp.gresikkab.go.id/?a=1'],
    'fragment' => ['https://mpp.gresikkab.go.id/layanan#bagian'],
    'schemeless host and path' => ['mpp.gresikkab.go.id/layanan'],
    'double slash path' => ['https://mpp.gresikkab.go.id//layanan'],
    'dotdot traversal' => ['https://mpp.gresikkab.go.id/../admin'],
    'nested dotdot traversal' => ['https://mpp.gresikkab.go.id/layanan/../admin'],
    'dot segment' => ['https://mpp.gresikkab.go.id/./layanan'],
    'trailing dot segment' => ['https://mpp.gresikkab.go.id/.'],
    'trailing dotdot segment' => ['https://mpp.gresikkab.go.id/..'],
    'percent encoded dotdot' => ['https://mpp.gresikkab.go.id/%2e%2e/admin'],
    'percent encoded slash' => ['https://mpp.gresikkab.go.id/layanan%2fadmin'],
    'backslash in path' => ['https://mpp.gresikkab.go.id/layanan\\admin'],
    'space in path' => ['https://mpp.gresikkab.go.id/layanan baru'],
    'hidden dot file segment' => ['https://mpp.gresikkab.go.id/.env'],
    'ipv4 url' => ['https://127.0.0.1/layanan'],
    'ipv6 url' => ['https://[::1]/layanan'],
    'wildcard url' => ['https://*.gresikkab.go.id/layanan'],
    'localhost url' => ['https://localhost/layanan'],
]);

test('TargetEntryPolicy validates standalone path edits strictly', function (string $badPath) {
    expect(fn () => (new TargetEntryPolicy)->assertValidPath($badPath))
        ->toThrow(DomainException::class);
})->with([
    'missing leading slash' => ['layanan'],
    'double slash' => ['//layanan'],
    'traversal' => ['/layanan/../secret'],
    'dot segment' => ['/./layanan'],
    'query' => ['/layanan?x=1'],
    'fragment' => ['/layanan#top'],
    'percent encoding' => ['/layanan%201'],
    'backslash' => ['/layanan\\x'],
    'dotfile' => ['/.git/config'],
    'control char' => ["/layanan\r\nHost: evil"],
]);

test('HttpsEndpoint and PinnedHttpsTransport build exact pinned HTTPS URL with custom path and redirects disabled', function () {
    $endpoint = HttpsEndpoint::publicHost('mpp.gresikkab.go.id', '172.67.75.136', '/layanan');
    $options = (new PinnedHttpsTransport)->options($endpoint, 'regular_user');

    expect($endpoint->path)->toBe('/layanan')
        ->and($endpoint->url())->toBe('https://mpp.gresikkab.go.id/layanan')
        ->and($options[CURLOPT_URL])->toBe('https://mpp.gresikkab.go.id/layanan')
        ->and($options[CURLOPT_RESOLVE])->toBe(['mpp.gresikkab.go.id:443:172.67.75.136'])
        ->and($options[CURLOPT_FOLLOWLOCATION])->toBeFalse()
        ->and($options[CURLOPT_MAXREDIRS])->toBe(0);
});
