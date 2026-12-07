<?php

function fixtureRequest(int $port, string $path, string $agent = 'Regular visitor', float $timeout = 5): string|false
{
    $socket = stream_socket_client("tcp://127.0.0.1:$port", $errno, $error, $timeout);
    if ($socket === false) {
        return false;
    }
    stream_set_timeout($socket, (int) $timeout, (int) (($timeout - (int) $timeout) * 1000000));
    fwrite($socket, "GET $path HTTP/1.1\r\nHost: 127.0.0.1:$port\r\nUser-Agent: $agent\r\nConnection: close\r\n\r\n");
    $response = stream_get_contents($socket);
    $timedOut = stream_get_meta_data($socket)['timed_out'];
    fclose($socket);

    return $timedOut ? false : $response;
}

test('standalone synthetic fixtures respond only through a dedicated loopback server', function () {
    $reservation = stream_socket_server('tcp://127.0.0.1:0', $errno, $error);
    expect($reservation)->not->toBeFalse();
    $address = stream_socket_get_name($reservation, false);
    $port = (int) substr(strrchr($address, ':'), 1);
    fclose($reservation);

    $router = dirname(__DIR__).'/Fixtures/router.php';
    $process = proc_open([PHP_BINARY, '-d', 'memory_limit=8M', '-d', 'output_buffering=0', '-d', 'zlib.output_compression=0', '-S', "127.0.0.1:$port", $router], [
        0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w'],
    ], $pipes, dirname(__DIR__, 2));
    expect($process)->toBeResource();

    try {
        $ready = false;
        for ($i = 0; $i < 100; $i++) {
            if (! proc_get_status($process)['running']) {
                break;
            }
            $socket = @stream_socket_client("tcp://127.0.0.1:$port", $errno, $error, 0.05);
            if ($socket) {
                fclose($socket);
                $ready = true;
                break;
            }
            usleep(50000);
        }
        expect($ready)->toBeTrue();
        $user = fixtureRequest($port, '/normal');
        expect($user)->toContain('X-Fixture-Server: synthetic-loopback')->toContain('200 OK');
        expect(fixtureRequest($port, '/normal', 'Googlebot simulated'))->toBe($user);
        expect(fixtureRequest($port, '/variation'))->not->toBe(fixtureRequest($port, '/variation', 'Googlebot simulated'));
        foreach (['/signal-bot' => true, '/signal-user' => false] as $path => $botHasSignal) {
            expect(str_contains(fixtureRequest($port, $path), 'PROMOSI SINTETIS'))->toBe(! $botHasSignal);
            expect(str_contains(fixtureRequest($port, $path, 'Googlebot simulated'), 'PROMOSI SINTETIS'))->toBe($botHasSignal);
        }
        $both = fixtureRequest($port, '/signal-both');
        expect($both)->toContain('PROMOSI SINTETIS')->toBe(fixtureRequest($port, '/signal-both', 'Googlebot simulated'));
        expect(fixtureRequest($port, '/education'))->toContain('Berita edukasi sintetis')->not->toContain('PROMOSI SINTETIS');
        expect(fixtureRequest($port, '/error'))->toContain('500 Internal Server Error');
        expect(fixtureRequest($port, '/redirect'))->toContain('302 Found')->toContain('Location: /normal')->not->toContain('Layanan publik sintetis');
        $socket = stream_socket_client("tcp://127.0.0.1:$port", $errno, $error, 5);
        expect($socket)->not->toBeFalse();
        try {
            stream_set_timeout($socket, 10);
            fwrite($socket, "GET /oversize HTTP/1.1\r\nHost: 127.0.0.1:$port\r\nConnection: close\r\n\r\n");
            $headers = '';
            while (($line = fgets($socket)) !== false && $line !== "\r\n") {
                $headers .= $line;
            }
            expect($headers)->toContain('200 OK')->toContain('X-Fixture-Server: synthetic-loopback')->not->toContain('Content-Length:');
            $bytes = 0;
            $tail = '';
            while (! feof($socket)) {
                $chunk = fread($socket, 65536);
                if ($chunk === false) {
                    break;
                }
                if (stream_get_meta_data($socket)['timed_out']) {
                    throw new RuntimeException('Oversize fixture read timed out');
                }
                $bytes += strlen($chunk);
                $tail = substr($tail.$chunk, -32);
            }
            expect($bytes)->toBeGreaterThan(8 * 1024 * 1024);
            expect($tail)->toEndWith('</p></body></html>');
        } finally {
            fclose($socket);
        }
        expect(fixtureRequest($port, '/missing'))->toContain('404 Not Found');
        expect(fixtureRequest($port, '/timeout', timeout: 0.2))->toBeFalse();
    } finally {
        proc_terminate($process);
        foreach ($pipes as $pipe) {
            fclose($pipe);
        }
        proc_close($process);
    }
});
