<?php

use App\Models\Scan;
use App\Network\FixtureFetcher;
use App\Network\FixtureObservationRecorder;
use App\Network\FixtureTransport;
use Symfony\Component\Process\Process;

test('a scan without explicit fixture mode is rejected before any request', function () {
    $transport = new class implements FixtureFetcher
    {
        public function url(): string
        {
            throw new RuntimeException('Transport must not be used');
        }

        public function fetch(string $mode, string $url, string $identity): array
        {
            throw new RuntimeException('Transport must not be used');
        }
    };
    $scan = Scan::factory()->create(['configuration' => []]);
    expect(fn () => (new FixtureObservationRecorder($transport))->record($scan))
        ->toThrow(LogicException::class, 'Scan must be explicitly marked as fixture.');
    expect($scan->observations()->count())->toBe(0);
});

test('records both fixture observations including a transport failure without storing bodies', function () {
    $transport = new class implements FixtureFetcher
    {
        public array $calls = [];

        public function url(): string
        {
            return 'http://127.0.0.1:12345/';
        }

        public function fetch(string $mode, string $url, string $identity): array
        {
            $this->calls[] = [$mode, $url, $identity];

            return $identity === 'regular_user'
                ? ['status' => 302, 'body' => 'SECRET_SYNTHETIC_BODY', 'truncated' => true, 'error' => null, 'user_agent' => 'fixture-user', 'location' => '/next']
                : ['status' => null, 'body' => '', 'truncated' => false, 'error' => 'curl_52', 'user_agent' => 'fixture-bot', 'location' => null];
        }
    };
    $scan = Scan::factory()->create(['configuration' => ['mode' => 'fixture']]);
    $before = now()->startOfSecond();

    (new FixtureObservationRecorder($transport))->record($scan);

    $observations = $scan->observations()->get()->keyBy('identity');
    expect($transport->calls)->toBe([
        ['fixture', $transport->url(), 'regular_user'],
        ['fixture', $transport->url(), 'bot_simulated'],
    ])->and($observations)->toHaveCount(2);

    foreach (['regular_user', 'bot_simulated'] as $identity) {
        $observation = $observations[$identity];
        expect($observation->requested_url)->toBe($transport->url())
            ->and($observation->request_time)->not->toBeNull()
            ->and($observation->request_time->greaterThanOrEqualTo($before))->toBeTrue()
            ->and($observation->request_time->lessThanOrEqualTo(now()->addSecond()))->toBeTrue()
            ->and($observation->duration_ms)->toBeInt()->toBeGreaterThanOrEqual(0)
            ->and(json_encode($observation->getAttributes()))->not->toContain('SECRET_SYNTHETIC_BODY');
    }

    expect($observations['regular_user']->response_status)->toBe(302)
        ->and($observations['regular_user']->user_agent)->toBe('fixture-user')
        ->and($observations['regular_user']->redirect_location)->toBe('/next')
        ->and($observations['regular_user']->error_type)->toBeNull()
        ->and($observations['regular_user']->is_truncated)->toBeTrue()
        ->and($observations['bot_simulated']->response_status)->toBeNull()
        ->and($observations['bot_simulated']->user_agent)->toBe('fixture-bot')
        ->and($observations['bot_simulated']->redirect_location)->toBeNull()
        ->and($observations['bot_simulated']->error_type)->toBe('curl_52')
        ->and($observations['bot_simulated']->is_truncated)->toBeFalse();
});

test('a repeated recording fails preflight without changing evidence or fetching again', function () {
    $transport = new class implements FixtureFetcher
    {
        public int $calls = 0;

        public function url(): string
        {
            return 'http://127.0.0.1:12345/';
        }

        public function fetch(string $mode, string $url, string $identity): array
        {
            $this->calls++;

            return ['status' => 200, 'body' => '', 'truncated' => false, 'error' => null, 'user_agent' => $identity, 'location' => null];
        }
    };
    $scan = Scan::factory()->create(['configuration' => ['mode' => 'fixture']]);
    $recorder = new FixtureObservationRecorder($transport);
    $recorder->record($scan);
    $original = $scan->observations()->orderBy('id')->get()->map->getAttributes()->all();
    expect($original)->toHaveCount(2)->and($transport->calls)->toBe(2);

    $exception = null;
    try {
        $recorder->record($scan);
    } catch (Throwable $caught) {
        // The contract requires rejection, not a particular exception type.
        $exception = $caught;
    }

    expect($exception)->not->toBeNull()
        ->and($transport->calls)->toBe(2)
        ->and($scan->observations()->orderBy('id')->get()->map->getAttributes()->all())->toBe($original);
});

test('real loopback transport records one response and one curl failure with the actual user agents', function () {
    $code = <<<'PHP'
    $server = stream_socket_server('tcp://127.0.0.1:0', $errno, $error);
    if (! $server) { fwrite(STDERR, $error); exit(1); }
    echo stream_socket_get_name($server, false)."\n";
    flush();
    for ($i = 0; $i < 2; $i++) {
        $client = stream_socket_accept($server, 10);
        if (! $client) { exit(2); }
        $headers = '';
        while (($line = fgets($client)) !== false && trim($line) !== '') { $headers .= $line; }
        echo base64_encode($headers)."\n";
        flush();
        if ($i === 0) {
            $body = 'SECRET_REAL_FIXTURE_BODY';
            fwrite($client, "HTTP/1.1 200 OK\r\nContent-Length: ".strlen($body)."\r\nConnection: close\r\n\r\n".$body);
        }
        fclose($client);
    }
    fclose($server);
    PHP;
    $server = new Process([PHP_BINARY, '-r', $code], base_path());
    $server->setTimeout(20);
    $server->start();

    try {
        $address = '';
        for ($i = 0; $i < 100 && ! str_contains($address, "\n"); $i++) {
            $address .= $server->getIncrementalOutput();
            if (! $server->isRunning()) {
                break;
            }
            usleep(50000);
        }
        expect(trim($address))->toMatch('/^127\.0\.0\.1:\d+$/');
        $port = (int) substr(strrchr(trim($address), ':'), 1);
        $transport = new FixtureTransport('127.0.0.1', $port, '/', 4096, 1, 2);
        $scan = Scan::factory()->create(['configuration' => ['mode' => 'fixture']]);

        (new FixtureObservationRecorder($transport))->record($scan);
        $server->wait();
        expect($server->isSuccessful())->toBeTrue($server->getErrorOutput());

        $requests = array_map('base64_decode', array_filter(explode("\n", trim($server->getIncrementalOutput()))));
        $observations = $scan->observations()->get()->keyBy('identity');
        expect($requests)->toHaveCount(2)->and($observations)->toHaveCount(2);
        foreach (['regular_user', 'bot_simulated'] as $index => $identity) {
            $observation = $observations[$identity];
            expect($observation->requested_url)->toBe("http://127.0.0.1:$port/")
                ->and($observation->user_agent)->not->toBeEmpty()
                ->and($requests[$index])->toContain('User-Agent: '.$observation->user_agent)
                ->and(json_encode($observation->getAttributes()))->not->toContain('SECRET_REAL_FIXTURE_BODY');
        }
        expect($observations['regular_user']->user_agent)->not->toBe($observations['bot_simulated']->user_agent)
            ->and($observations['bot_simulated']->user_agent)->toContain('Googlebot')
            ->and($observations['regular_user']->response_status)->toBe(200)
            ->and($observations['regular_user']->error_type)->toBeNull()
            ->and($observations['bot_simulated']->response_status)->toBeNull()
            ->and($observations['bot_simulated']->error_type)->toStartWith('curl_');
    } finally {
        $server->stop();
    }
});

test('real loopback transport records two successful fixture responses', function () {
    $code = <<<'PHP'
    $server = stream_socket_server('tcp://127.0.0.1:0', $errno, $error);
    if (! $server) { fwrite(STDERR, $error); exit(1); }
    echo stream_socket_get_name($server, false)."\n";
    flush();
    for ($i = 0; $i < 2; $i++) {
        $client = stream_socket_accept($server, 10);
        if (! $client) { exit(2); }
        $headers = '';
        while (($line = fgets($client)) !== false && trim($line) !== '') { $headers .= $line; }
        echo base64_encode($headers)."\n";
        flush();
        $body = 'SECRET_SUCCESS_FIXTURE_BODY';
        fwrite($client, "HTTP/1.1 200 OK\r\nContent-Length: ".strlen($body)."\r\nConnection: close\r\n\r\n".$body);
        fclose($client);
    }
    fclose($server);
    PHP;
    $server = new Process([PHP_BINARY, '-r', $code], base_path());
    $server->setTimeout(20);
    $server->start();

    try {
        $address = '';
        for ($i = 0; $i < 100 && ! str_contains($address, "\n"); $i++) {
            $address .= $server->getIncrementalOutput();
            if (! $server->isRunning()) {
                break;
            }
            usleep(50000);
        }
        expect(trim($address))->toMatch('/^127\.0\.0\.1:\d+$/');
        $port = (int) substr(strrchr(trim($address), ':'), 1);
        $transport = new FixtureTransport('127.0.0.1', $port, '/', 4096, 1, 2);
        $scan = Scan::factory()->create(['configuration' => ['mode' => 'fixture']]);

        (new FixtureObservationRecorder($transport))->record($scan);
        $server->wait();
        expect($server->isSuccessful())->toBeTrue($server->getErrorOutput());

        $requests = array_map('base64_decode', array_filter(explode("\n", trim($server->getIncrementalOutput()))));
        $observations = $scan->observations()->get()->keyBy('identity');
        expect($requests)->toHaveCount(2)->and($observations)->toHaveCount(2);
        foreach (['regular_user', 'bot_simulated'] as $index => $identity) {
            $observation = $observations[$identity];
            expect($requests[$index])->toStartWith('GET / HTTP/')
                ->and($observation->requested_url)->toBe("http://127.0.0.1:$port/")
                ->and($observation->user_agent)->not->toBeEmpty()
                ->and($requests[$index])->toContain('User-Agent: '.$observation->user_agent)
                ->and($observation->response_status)->toBe(200)
                ->and($observation->error_type)->toBeNull()
                ->and($observation->redirect_location)->toBeNull()
                ->and($observation->is_truncated)->toBeFalse()
                ->and(json_encode($observation->getAttributes()))->not->toContain('SECRET_SUCCESS_FIXTURE_BODY');
        }
        expect($observations['regular_user']->user_agent)->not->toBe($observations['bot_simulated']->user_agent)
            ->and($observations['bot_simulated']->user_agent)->toContain('Googlebot');
    } finally {
        $server->stop();
    }
});
