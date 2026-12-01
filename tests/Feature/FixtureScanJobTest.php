<?php

use App\Models\Scan;
use App\Models\Target;
use App\Network\FixtureFetcher;
use App\Network\FixtureObservationRecorder;
use App\Scanning\FixtureScanOrchestrator;
use Illuminate\Support\Sleep;

function orchestrationFetcher(array $responses): FixtureFetcher
{
    return new class($responses) implements FixtureFetcher
    {
        public array $calls = [];

        public function __construct(private array $responses) {}

        public function url(): string
        {
            return 'http://127.0.0.1:18987/normal';
        }

        public function fetch(string $mode, string $url, string $identity): array
        {
            $this->calls[] = [$mode, $url, $identity];

            return array_shift($this->responses);
        }
    };
}

function fixtureResponse(?string $error = null): array
{
    return [
        'status' => $error === null ? 200 : null,
        'body' => $error === null ? '<title>Fixture</title><p>Konten sintetis</p>' : '',
        'truncated' => false,
        'error' => $error,
        'user_agent' => 'fixture-agent',
        'location' => null,
        'content_type' => 'text/html; charset=utf-8',
    ];
}

test('orchestrator atomically claims a scan and performs at most two requests once', function () {
    Sleep::fake();
    $fetcher = orchestrationFetcher([fixtureResponse(), fixtureResponse()]);
    app()->instance(FixtureFetcher::class, $fetcher);
    $scan = Scan::factory()->create([
        'target_id' => Target::factory()->create(['is_active' => true]),
        'status' => 'queued', 'started_at' => null, 'finished_at' => null,
        'configuration' => ['mode' => 'fixture', 'request_delay_seconds' => 2],
    ]);
    $orchestrator = app(FixtureScanOrchestrator::class);

    $orchestrator->run($scan->id);
    $orchestrator->run($scan->id);

    expect($fetcher->calls)->toHaveCount(2)
        ->and(array_column($fetcher->calls, 2))->toBe(['regular_user', 'bot_simulated'])
        ->and($scan->fresh()->status)->toBe('completed')
        ->and($scan->fresh()->started_at)->not->toBeNull()
        ->and($scan->fresh()->finished_at)->not->toBeNull()
        ->and($scan->observations()->count())->toBe(2);
    Sleep::assertSequence([Sleep::for(2)->seconds()]);
});

test('one identity failure is stored and the other identity is still requested', function () {
    Sleep::fake();
    $fetcher = orchestrationFetcher([fixtureResponse('curl_28'), fixtureResponse()]);
    app()->instance(FixtureFetcher::class, $fetcher);
    $scan = Scan::factory()->create([
        'target_id' => Target::factory()->create(['is_active' => true]),
        'status' => 'queued', 'started_at' => null, 'finished_at' => null,
        'configuration' => ['mode' => 'fixture', 'request_delay_seconds' => 2],
    ]);

    app(FixtureScanOrchestrator::class)->run($scan->id);

    expect($fetcher->calls)->toHaveCount(2)
        ->and($scan->fresh()->status)->toBe('partial')
        ->and($scan->observations()->whereNotNull('error_type')->count())->toBe(1)
        ->and($scan->observations()->whereNull('error_type')->count())->toBe(1);
});

test('target disabled before processing is cancelled without fetching', function () {
    Sleep::fake();
    $fetcher = orchestrationFetcher([fixtureResponse(), fixtureResponse()]);
    app()->instance(FixtureFetcher::class, $fetcher);
    $scan = Scan::factory()->create([
        'target_id' => Target::factory()->create(['is_active' => false]),
        'status' => 'queued', 'started_at' => null, 'finished_at' => null,
        'configuration' => ['mode' => 'fixture', 'request_delay_seconds' => 2],
    ]);

    app(FixtureScanOrchestrator::class)->run($scan->id);

    expect($fetcher->calls)->toBeEmpty()
        ->and($scan->fresh()->status)->toBe('cancelled')
        ->and($scan->fresh()->finished_at)->not->toBeNull()
        ->and($scan->observations()->count())->toBe(0);
    Sleep::assertNeverSlept();
});

test('unexpected recorder failure finalizes the scan instead of leaving it running', function () {
    $fetcher = new class implements FixtureFetcher
    {
        public function url(): string
        {
            return 'http://127.0.0.1:18987/normal';
        }

        public function fetch(string $mode, string $url, string $identity): array
        {
            throw new RuntimeException('Synthetic secret exception');
        }
    };
    app()->instance(FixtureFetcher::class, $fetcher);
    $scan = Scan::factory()->create([
        'target_id' => Target::factory()->create(['is_active' => true]),
        'status' => 'queued', 'started_at' => null, 'finished_at' => null,
        'configuration' => ['mode' => 'fixture', 'request_delay_seconds' => 2],
    ]);

    app(FixtureScanOrchestrator::class)->run($scan->id);

    expect($scan->fresh()->status)->toBe('failed')
        ->and($scan->fresh()->finished_at)->not->toBeNull()
        ->and($scan->fresh()->failure_reason)->not->toContain('secret')
        ->and($scan->observations()->count())->toBe(0);
});

test('retry uses a new scan and preserves evidence from the terminal scan', function () {
    Sleep::fake();
    $firstFetcher = orchestrationFetcher([fixtureResponse(), fixtureResponse()]);
    $target = Target::factory()->create(['is_active' => true]);
    $first = Scan::factory()->create([
        'target_id' => $target,
        'status' => 'queued', 'started_at' => null, 'finished_at' => null,
        'configuration' => ['mode' => 'fixture', 'request_delay_seconds' => 2],
    ]);
    (new FixtureScanOrchestrator(new FixtureObservationRecorder($firstFetcher)))->run($first->id);
    $evidence = $first->observations()->orderBy('id')->get()->map->getAttributes()->all();

    $secondFetcher = orchestrationFetcher([fixtureResponse('curl_28'), fixtureResponse()]);
    $retry = Scan::query()->create([
        'target_id' => $target->id,
        'trigger' => 'manual',
        'status' => 'queued',
        'checker_version' => 'fixture-orchestrator-1.0.0',
        'configuration' => ['mode' => 'fixture', 'request_delay_seconds' => 2],
    ]);
    (new FixtureScanOrchestrator(new FixtureObservationRecorder($secondFetcher)))->run($retry->id);

    expect($retry->id)->not->toBe($first->id)
        ->and($retry->fresh()->status)->toBe('partial')
        ->and($first->fresh()->status)->toBe('completed')
        ->and($first->observations()->orderBy('id')->get()->map->getAttributes()->all())->toBe($evidence);
});
