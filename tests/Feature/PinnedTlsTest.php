<?php

use App\Network\HttpsEndpoint;
use App\Network\PinnedHttpsTransport;
use Tests\Support\TlsFixture;

test('real TLS verifies chain hostname and SNI using a pinned loopback address', function (string $ip) {
    $fixture = new TlsFixture($ip);
    try {
        $endpoint = HttpsEndpoint::loopbackFixture('approved.test', $ip, $fixture->port, $fixture->caFile);
        $result = (new PinnedHttpsTransport)->fetch($endpoint, 'bot_simulated');
        expect($result['error'])->toBeNull()->and($result['body'])->toBe('OK')
            ->and($fixture->received())->toContain("Host: approved.test:{$fixture->port}")
            ->toContain('Googlebot simulation; not Googlebot')->not->toContain('Cookie:')->not->toContain('Authorization:');
        // The server default cert is wrong.test; success requires SNI approved.test.
    } finally {
        $fixture->close();
    }
})->with(['127.0.0.1', '::1']);

test('real TLS rejects wrong hostname and expired certificate without fallback', function (bool $expired, string $host) {
    $fixture = new TlsFixture(expired: $expired);
    try {
        $endpoint = HttpsEndpoint::loopbackFixture($host, '127.0.0.1', $fixture->port, $fixture->caFile);
        $result = (new PinnedHttpsTransport)->fetch($endpoint, 'regular_user');
        expect($result['error'])->toBe('curl_60')
            ->and($result['body'])->toBe('')->and($fixture->received())->toBe('');
    } finally {
        $fixture->close();
    }
})->with([[false, 'mismatch.test'], [true, 'approved.test']]);

test('real TLS rejects an untrusted CA', function () {
    $fixture = new TlsFixture;
    $other = new TlsFixture;
    try {
        $endpoint = HttpsEndpoint::loopbackFixture('approved.test', '127.0.0.1', $fixture->port, $other->caFile);
        expect((new PinnedHttpsTransport)->fetch($endpoint, 'regular_user')['error'])->toBe('curl_60')
            ->and($fixture->received())->toBe('');
    } finally {
        $fixture->close();
        $other->close();
    }
});

test('real HTTPS enforces the exact two MiB streaming boundary', function (int $size) {
    $fixture = new TlsFixture(response: "HTTP/1.1 200 OK\r\nContent-Length: $size\r\nConnection: close\r\n\r\n".str_repeat('x', $size));
    try {
        $endpoint = HttpsEndpoint::loopbackFixture('approved.test', '127.0.0.1', $fixture->port, $fixture->caFile);
        $result = (new PinnedHttpsTransport)->fetch($endpoint, 'regular_user');
        expect(strlen($result['body']))->toBe(min($size, 2097152))
            ->and($result['truncated'])->toBe($size > 2097152)
            ->and($result['error'])->toBe($size > 2097152 ? 'body_limit' : null);
    } finally {
        $fixture->close();
    }
})->with([2097151, 2097152, 2097153]);

test('real HTTPS timeout is bounded and redirects never open a second connection', function () {
    $listener = stream_socket_server('tcp://127.0.0.1:0', $errno, $error);
    $address = stream_socket_get_name($listener, false);
    $fixture = new TlsFixture(response: "HTTP/1.1 302 Found\r\nLocation: http://user:secret@$address/next?secret=1#private\r\nContent-Length: 0\r\nConnection: close\r\n\r\n");
    try {
        $endpoint = HttpsEndpoint::loopbackFixture('approved.test', '127.0.0.1', $fixture->port, $fixture->caFile);
        $result = (new PinnedHttpsTransport)->fetch($endpoint, 'regular_user');
        expect($result['status'])->toBe(302)->and($result['location'])->toBe("http://$address/next");
        $read = [$listener];
        $write = null;
        $except = null;
        expect(stream_select($read, $write, $except, 0, 200000))->toBe(0);
    } finally {
        $fixture->close();
        fclose($listener);
    }
    $slow = new TlsFixture(delay: 3);
    try {
        $endpoint = HttpsEndpoint::loopbackFixture('approved.test', '127.0.0.1', $slow->port, $slow->caFile);
        $start = microtime(true);
        expect((new PinnedHttpsTransport(connectTimeout: 1, timeout: 1))->fetch($endpoint, 'regular_user')['error'])
            ->toBe('curl_'.CURLE_OPERATION_TIMEDOUT)
            ->and(microtime(true) - $start)->toBeLessThan(2.5);
    } finally {
        $slow->close();
    }
});
