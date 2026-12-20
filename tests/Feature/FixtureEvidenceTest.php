<?php

use App\Models\Scan;
use App\Network\FixtureFetcher;
use App\Network\FixtureObservationRecorder;
use App\Network\FixtureTransport;
use Symfony\Component\Process\Process;

function evidenceFetcher(array $response): FixtureFetcher
{
    return new class($response) implements FixtureFetcher
    {
        public function __construct(private array $response) {}

        public function url(): string
        {
            return 'http://127.0.0.1:12345/';
        }

        public function fetch(string $mode, string $url, string $identity): array
        {
            return array_replace([
                'status' => 200, 'body' => '<title>Judul</title><p>Isi sintetis</p>',
                'truncated' => false, 'error' => null, 'user_agent' => $identity,
                'location' => null, 'content_type' => 'text/html; charset=utf-8',
            ], $this->response);
        }
    };
}

test('fixture evidence extracts bounded UTF-8 text without HTML scripts or styles', function () {
    $title = str_repeat('é', 220);
    $text = str_repeat('界', 1100);
    $body = "<html><head><title>$title</title><style>STYLE_SECRET</style></head><body><p>$text</p><script>SCRIPT_SECRET</script></body></html>";
    $scan = Scan::factory()->create(['configuration' => ['mode' => 'fixture']]);
    (new FixtureObservationRecorder(evidenceFetcher(['body' => $body])))->record($scan);

    $observations = $scan->observations()->get();
    expect($observations)->toHaveCount(2);
    foreach ($observations as $observation) {
        expect($observation->html_title)->toBe(mb_substr($title, 0, 200))
            ->and(mb_check_encoding($observation->html_title, 'UTF-8'))->toBeTrue()
            ->and($observation->selected_text_snippet)->not->toBeEmpty()
            ->and(mb_strlen($observation->selected_text_snippet, 'UTF-8'))->toBeLessThanOrEqual(1000)
            ->and(mb_check_encoding($observation->selected_text_snippet, 'UTF-8'))->toBeTrue()
            ->and($observation->selected_text_snippet)->toContain('界')
            ->not->toContain('SCRIPT_SECRET', 'STYLE_SECRET', '<p>')
            ->and(json_encode($observation->getAttributes(), JSON_UNESCAPED_UNICODE))->not->toContain($body, 'SCRIPT_SECRET', 'STYLE_SECRET');
    }
});

test('fixture evidence skips unsafe or unavailable bodies', function (array $response) {
    $scan = Scan::factory()->create(['configuration' => ['mode' => 'fixture']]);
    (new FixtureObservationRecorder(evidenceFetcher($response)))->record($scan);

    $observations = $scan->observations()->get();
    expect($observations)->toHaveCount(2);
    foreach ($observations as $observation) {
        expect($observation->html_title)->toBeNull()
            ->and($observation->selected_text_snippet)->toBeNull();
    }
})->with([
    'missing content type' => [['content_type' => null]],
    'transport error' => [['error' => 'curl_52']],
    'truncated' => [['truncated' => true]],
    'invalid UTF-8' => [['body' => "<title>Invalid</title><p>\xFF</p>"]],
    'over 2097152 bytes' => [['body' => '<title>Large</title><p>'.str_repeat('x', 2097153).'</p>']],
    'external entity declaration' => [['body' => '<!DOCTYPE html SYSTEM "file:///sensitive"><title>Secret</title><p>Text</p>']],
]);

test('fixture text includes hidden content without retaining attributes', function () {
    $scan = Scan::factory()->create(['configuration' => ['mode' => 'fixture']]);
    (new FixtureObservationRecorder(evidenceFetcher(['body' => '<!doctype html><title>Synthetic</title><p hidden data-secret="private">Hidden text</p>'])))->record($scan);
    $observation = $scan->observations()->firstOrFail();
    expect($observation->html_title)->toBe('Synthetic')
        ->and($observation->selected_text_snippet)->toContain('Hidden text')->not->toContain('data-secret', 'private');
});

test('second transport exception is recorded safely and preserves the first observation', function () {
    $fetcher = new class implements FixtureFetcher
    {
        public int $calls = 0;

        public function url(): string
        {
            return 'http://127.0.0.1:12345/';
        }

        public function fetch(string $mode, string $url, string $identity): array
        {
            if (++$this->calls === 2) {
                throw new RuntimeException('Synthetic second fetch failure');
            }

            return ['status' => 200, 'body' => '<title>First</title><p>First evidence</p>',
                'truncated' => false, 'error' => null, 'user_agent' => $identity,
                'location' => null, 'content_type' => 'text/html; charset=utf-8'];
        }
    };
    $scan = Scan::factory()->create(['configuration' => ['mode' => 'fixture']]);
    $recorder = new FixtureObservationRecorder($fetcher);
    $recorder->record($scan);
    $original = $scan->observations()->orderBy('id')->get()->map->getAttributes()->all();
    expect($original)->toHaveCount(2)->and($original[0]['identity'])->toBe('regular_user')
        ->and($original[0]['html_title'])->toBe('First')
        ->and($original[0]['selected_text_snippet'])->toContain('First evidence')
        ->and($original[1]['identity'])->toBe('bot_simulated')
        ->and($original[1]['error_type'])->toBe('transport_exception')
        ->and(json_encode($original[1]))->not->toContain('Synthetic second fetch failure');

    expect(fn () => $recorder->record($scan))->toThrow(LogicException::class);
    expect($fetcher->calls)->toBe(2)
        ->and($scan->observations()->orderBy('id')->get()->map->getAttributes()->all())->toBe($original);
});

test('real loopback responses expose content type and persist evidence for both identities', function () {
    $code = <<<'PHP'
    $server = stream_socket_server('tcp://127.0.0.1:0', $errno, $error);
    if (! $server) { fwrite(STDERR, $error); exit(1); }
    echo stream_socket_get_name($server, false)."\n";
    flush();
    for ($i = 0; $i < 2; $i++) {
        $client = stream_socket_accept($server, 10);
        if (! $client) { exit(2); }
        while (($line = fgets($client)) !== false && trim($line) !== '') {}
        $body = '<html><head><title>Fixture title '. $i .'</title></head><body><p>Fixture body '. $i .'</p></body></html>';
        fwrite($client, "HTTP/1.1 200 OK\r\nContent-Type: text/html; charset=utf-8\r\nContent-Length: ".strlen($body)."\r\nConnection: close\r\n\r\n".$body);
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
        $fetcher = new class(new FixtureTransport('127.0.0.1', $port, '/', 4096, 1, 2)) implements FixtureFetcher
        {
            public array $responses = [];

            public function __construct(private FixtureTransport $transport) {}

            public function url(): string
            {
                return $this->transport->url();
            }

            public function fetch(string $mode, string $url, string $identity): array
            {
                return $this->responses[$identity] = $this->transport->fetch($mode, $url, $identity);
            }
        };
        $scan = Scan::factory()->create(['configuration' => ['mode' => 'fixture']]);
        (new FixtureObservationRecorder($fetcher))->record($scan);
        $server->wait();
        expect($server->isSuccessful())->toBeTrue($server->getErrorOutput());
        $observations = $scan->observations()->get()->keyBy('identity');
        expect($observations)->toHaveCount(2);
        foreach (['regular_user', 'bot_simulated'] as $index => $identity) {
            expect($fetcher->responses[$identity]['content_type'] ?? null)->toBe('text/html; charset=utf-8')
                ->and($observations[$identity]->html_title)->toBe("Fixture title $index")
                ->and($observations[$identity]->selected_text_snippet)->toContain("Fixture body $index")
                ->and(json_encode($observations[$identity]->getAttributes()))->not->toContain('<html>', '<p>');
        }
    } finally {
        $server->stop();
    }
});
