<?php

use App\Network\FixtureTransport;

function withRawFixtureResponse(string $response, callable $check): void
{
    $code = <<<'PHP'
    $server = stream_socket_server('tcp://127.0.0.1:0', $errno, $error);
    if (! $server) { fwrite(STDERR, $error); exit(1); }
    echo stream_socket_get_name($server, false)."\n";
    flush();
    $response = stream_get_contents(STDIN);
    $client = stream_socket_accept($server, 10);
    if (! $client) { exit(2); }
    while (($line = fgets($client)) !== false && trim($line) !== '') {}
    fwrite($client, $response);
    fclose($client);
    fclose($server);
    PHP;
    $process = proc_open([PHP_BINARY, '-r', $code], [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
    expect($process)->toBeResource();

    try {
        $address = trim((string) fgets($pipes[1]));
        expect($address)->toMatch('/^127\.0\.0\.1:\d+$/');
        $port = (int) substr(strrchr($address, ':'), 1);
        fwrite($pipes[0], $response);
        fclose($pipes[0]);
        unset($pipes[0]);
        $transport = new FixtureTransport('127.0.0.1', $port, '/', 128, 1, 2);
        $check($transport->fetch('fixture', "http://127.0.0.1:$port/", 'regular_user'));
    } finally {
        foreach ($pipes as $pipe) {
            fclose($pipe);
        }
        proc_terminate($process);
        proc_close($process);
    }
}

test('location is sanitized without following a redirect', function (string $location, string $expected) {
    $listener = stream_socket_server('tcp://127.0.0.1:0', $errno, $error);
    expect($listener)->toBeResource();

    try {
        $port = (int) substr(strrchr(stream_socket_get_name($listener, false), ':'), 1);
        $location = str_replace('{port}', (string) $port, $location);
        $expected = str_replace('{port}', (string) $port, $expected);
        $response = "HTTP/1.1 302 Found\r\nLocation: $location\r\nContent-Length: 0\r\nConnection: close\r\n\r\n";
        withRawFixtureResponse($response, function (array $result) use ($expected, $listener) {
            expect($result['status'])->toBe(302)->and($result['error'])->toBeNull();
            $read = [$listener];
            $write = null;
            $except = null;
            expect(stream_select($read, $write, $except, 0, 200000))->toBe(0);
            expect($result['location'])->toBe($expected);
        });
    } finally {
        fclose($listener);
    }
})->with([
    'relative' => ['/path/next?token=secret#fragment', '/path/next'],
    'absolute with credentials' => ['http://user:password@127.0.0.1:{port}/next?token=secret#fragment', 'http://127.0.0.1:{port}/next'],
    'invalid' => ['http://[invalid/secret?token=secret', '[redacted]'],
    'control character' => ["/path\x01secret?token=secret#fragment", '[redacted]'],
]);

test('oversized response headers are rejected by the real transport', function () {
    $headers = str_repeat('X-Padding: '.str_repeat('a', 1000)."\r\n", 70);
    withRawFixtureResponse("HTTP/1.1 200 OK\r\n".$headers."Content-Length: 2\r\n\r\nOK", function (array $result) {
        expect($result['error'])->toBe('header_limit')->and($result['body'])->toBe('');
    });
});

test('body limit handles the exact boundary', function (int $size, bool $truncated) {
    $body = str_repeat('x', $size);
    withRawFixtureResponse("HTTP/1.1 200 OK\r\nContent-Length: $size\r\n\r\n".$body, function (array $result) use ($size, $truncated) {
        expect(strlen($result['body']))->toBe(min($size, 128))
            ->and($result['truncated'])->toBe($truncated)
            ->and($result['error'])->toBe($truncated ? 'body_limit' : null);
    });
})->with([[127, false], [128, false], [129, true]]);

test('header limit handles the exact boundary', function (int $size, ?string $error) {
    $start = "HTTP/1.1 200 OK\r\n";
    $end = "Content-Length: 0\r\n\r\n";
    $padding = '';
    while (strlen($start.$padding.$end) + 1013 <= $size) {
        $padding .= 'X-Padding: '.str_repeat('a', 1000)."\r\n";
    }
    $remaining = $size - strlen($start.$padding.$end);
    if ($remaining > 0) {
        $padding .= 'X: '.str_repeat('a', $remaining - 5)."\r\n";
    }
    withRawFixtureResponse($start.$padding.$end, function (array $result) use ($error) {
        expect($result['error'])->toBe($error);
    });
})->with([[65536, null], [65537, 'header_limit']]);

test('content type is restricted to a single final strict html utf8 header', function (string $headers, ?string $expected) {
    withRawFixtureResponse($headers."Content-Length: 0\r\nConnection: close\r\n\r\n", function (array $result) use ($expected) {
        expect($result['error'])->toBeNull()->and($result['content_type'])->toBe($expected);
    });
})->with([
    'normalized' => ["HTTP/1.1 200 OK\r\nContent-Type: text/html; charset=utf-8\r\n", 'text/html; charset=utf-8'],
    'case quotes and whitespace' => ["HTTP/1.1 200 OK\r\ncontent-type: \tTEXT/HTML \t;\tCHARSET = \"UTF-8\" \t\r\n", 'text/html; charset=utf-8'],
    'missing' => ["HTTP/1.1 200 OK\r\n", null],
    'non html' => ["HTTP/1.1 200 OK\r\nContent-Type: application/json; charset=utf-8\r\n", null],
    'missing charset' => ["HTTP/1.1 200 OK\r\nContent-Type: text/html\r\n", null],
    'extra parameter' => ["HTTP/1.1 200 OK\r\nContent-Type: text/html; charset=utf-8; x=y\r\n", null],
    'control character' => ["HTTP/1.1 200 OK\r\nContent-Type: text/html; charset=utf-8\x01\r\n", null],
    'vertical whitespace' => ["HTTP/1.1 200 OK\r\nContent-Type: text/html;\x0bcharset=utf-8\r\n", null],
    'duplicate valid' => ["HTTP/1.1 200 OK\r\nContent-Type: text/html; charset=utf-8\r\nContent-Type: text/html; charset=utf-8\r\n", null],
    'invalid then valid' => ["HTTP/1.1 200 OK\r\nContent-Type: invalid\r\nContent-Type: text/html; charset=utf-8\r\n", null],
    'valid then invalid' => ["HTTP/1.1 200 OK\r\nContent-Type: text/html; charset=utf-8\r\nContent-Type: invalid\r\n", null],
    'interim discarded' => ["HTTP/1.1 100 Continue\r\nContent-Type: text/html; charset=utf-8\r\n\r\nHTTP/1.1 200 OK\r\n", null],
    'final after interim duplicates' => ["HTTP/1.1 100 Continue\r\nContent-Type: invalid\r\nContent-Type: invalid\r\n\r\nHTTP/1.1 200 OK\r\nContent-Type: text/html; charset=utf-8\r\n", 'text/html; charset=utf-8'],
    'final duplicates after interim' => ["HTTP/1.1 100 Continue\r\nContent-Type: text/html; charset=utf-8\r\n\r\nHTTP/1.1 200 OK\r\nContent-Type: invalid\r\nContent-Type: text/html; charset=utf-8\r\n", null],
]);
