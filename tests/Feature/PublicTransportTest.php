<?php

use App\Network\HttpsEndpoint;
use App\Network\PinnedHttpsTransport;

test('public transport contract pins the IP while preserving HTTPS hostname TLS and limits', function (string $ip, string $resolve) {
    $transport = new PinnedHttpsTransport;
    $options = $transport->options(HttpsEndpoint::publicHost('approved.test', $ip), 'regular_user');
    expect($options[CURLOPT_URL])->toBe('https://approved.test/')
        ->and($options[CURLOPT_RESOLVE])->toBe([$resolve])
        ->and($options[CURLOPT_SSL_VERIFYPEER])->toBeTrue()
        ->and($options[CURLOPT_SSL_VERIFYHOST])->toBe(2)
        ->and($options[CURLOPT_FOLLOWLOCATION])->toBeFalse()
        ->and($options[CURLOPT_MAXREDIRS])->toBe(0)
        ->and($options[CURLOPT_PROXY])->toBe('')
        ->and($options[CURLOPT_NOPROXY])->toBe('*')
        ->and($options[CURLOPT_PROTOCOLS])->toBe(CURLPROTO_HTTPS)
        ->and($options[CURLOPT_CONNECTTIMEOUT])->toBe(5)
        ->and($options[CURLOPT_TIMEOUT])->toBe(15)
        ->and($options[CURLOPT_FRESH_CONNECT])->toBeTrue()
        ->and($options[CURLOPT_FORBID_REUSE])->toBeTrue();
})->with([['8.8.8.8', 'approved.test:443:8.8.8.8'], ['2606:4700:4700::1111', 'approved.test:443:[2606:4700:4700::1111]']]);

test('test environment cannot connect a public endpoint even with configuration enabled', function () {
    config()->set(['public-network.enabled' => true, 'public-network.transport_verified' => true]);
    expect(fn () => (new PinnedHttpsTransport)->fetch(HttpsEndpoint::publicHost('approved.test', '8.8.8.8'), 'regular_user'))
        ->toThrow(DomainException::class);
});

test('public endpoint rejects internal pin addresses without a bypass switch', function (string $ip) {
    expect(fn () => HttpsEndpoint::publicHost('approved.test', $ip))->toThrow(DomainException::class);
})->with(['127.0.0.1', '::1', '169.254.169.254', '::ffff:127.0.0.1']);

test('public transport limits cannot be loosened', function (int $bytes, int $connect, int $total) {
    expect(fn () => new PinnedHttpsTransport($bytes, $connect, $total))->toThrow(DomainException::class);
})->with([[2097153, 5, 15], [1, 6, 15], [1, 5, 16], [0, 1, 1]]);
