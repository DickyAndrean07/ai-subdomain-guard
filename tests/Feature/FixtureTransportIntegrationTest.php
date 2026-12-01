<?php

use App\Network\FixtureTransport;
use Symfony\Component\Process\Process;

test('transport checks the real synthetic router using fixed identities and exact paths', function () {
    $reservation = stream_socket_server('tcp://127.0.0.1:0', $errno, $error);
    expect($reservation)->not->toBeFalse();
    $port = (int) substr(strrchr(stream_socket_get_name($reservation, false), ':'), 1);
    fclose($reservation);

    $server = new Process([PHP_BINARY, '-S', "127.0.0.1:$port", base_path('tests/Fixtures/router.php')], base_path());
    $server->start();
    try {
        $ready = false;
        for ($i = 0; $i < 100; $i++) {
            if (! $server->isRunning()) {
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

        foreach (['/normal', '/variation', '/signal-bot', '/signal-user', '/signal-both', '/education', '/error', '/redirect', '/oversize', '/timeout'] as $path) {
            $transport = new FixtureTransport('127.0.0.1', $port, $path, $path === '/oversize' ? 128 : 4096, 1, 2);
            $url = "http://127.0.0.1:$port$path";
            if ($path === '/timeout') {
                expect($transport->fetch('fixture', $url, 'regular_user')['error'])->toBe('curl_'.CURLE_OPERATION_TIMEDOUT);

                continue;
            }
            $user = $transport->fetch('fixture', $url, 'regular_user');
            $bot = $transport->fetch('fixture', $url, 'bot_simulated');
            expect($user['user_agent'])->not->toBe($bot['user_agent']);
            expect($bot['user_agent'])->toContain('Googlebot');
            if ($path === '/oversize') {
                expect($user['truncated'])->toBeTrue()->and($user['error'])->toBe('body_limit')->and(strlen($user['body']))->toBe(128);
            } else {
                expect($user['status'])->toBe(match ($path) {
                    '/error' => 500, '/redirect' => 302, default => 200
                });
            }
            if (in_array($path, ['/signal-bot', '/signal-user', '/variation'], true)) {
                expect($user['body'])->not->toBe($bot['body']);
            }
            if (in_array($path, ['/normal', '/signal-both', '/education'], true)) {
                expect($user['body'])->toBe($bot['body']);
            }
            if (in_array($path, ['/signal-bot', '/signal-user', '/signal-both'], true)) {
                expect(str_contains($user['body'], 'PROMOSI SINTETIS'))->toBe($path !== '/signal-bot');
                expect(str_contains($bot['body'], 'PROMOSI SINTETIS'))->toBe($path !== '/signal-user');
            }
            if ($path === '/redirect') {
                expect($user['body'])->toContain('Redirect sintetis')->not->toContain('Layanan publik sintetis');
                $redirectLocation = $user['location'];
            }
        }
        expect($redirectLocation)->toBe('/normal');
    } finally {
        $server->stop();
    }
});

test('standalone transport security checks run in the standard suite', function (string $script) {
    $process = new Process([PHP_BINARY, base_path('tests/Transport/'.$script)], base_path());
    $process->setTimeout(20);
    $process->run();
    expect($process->isSuccessful())->toBeTrue($process->getOutput().$process->getErrorOutput());
})->with(['FixtureTransportTest.php', 'FixtureTransportFakeTest.php']);
