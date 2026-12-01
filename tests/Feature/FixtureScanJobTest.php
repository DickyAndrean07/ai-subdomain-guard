<?php

use App\Models\Observation;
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

test('transport exception is isolated to its identity and the scan remains partial', function (string $throwingIdentity) {
    Sleep::fake();
    $fetcher = new class($throwingIdentity) implements FixtureFetcher
    {
        public array $calls = [];

        public function __construct(private string $throwingIdentity) {}

        public function url(): string
        {
            return 'http://127.0.0.1:18987/normal';
        }

        public function fetch(string $mode, string $url, string $identity): array
        {
            $this->calls[] = $identity;
            if ($identity === $this->throwingIdentity) {
                throw new RuntimeException('SECRET transport detail must not persist');
            }

            return fixtureResponse();
        }
    };
    app()->instance(FixtureFetcher::class, $fetcher);
    $scan = Scan::factory()->create([
        'target_id' => Target::factory()->create(['is_active' => true]),
        'status' => 'queued', 'started_at' => null, 'finished_at' => null,
        'configuration' => ['mode' => 'fixture', 'request_delay_seconds' => 2],
    ]);

    app(FixtureScanOrchestrator::class)->run($scan->id);

    $observations = $scan->observations()->get()->keyBy('identity');
    expect($fetcher->calls)->toBe(['regular_user', 'bot_simulated'])
        ->and($observations)->toHaveCount(2)
        ->and($observations[$throwingIdentity]->error_type)->toBe('transport_exception')
        ->and($observations[$throwingIdentity]->response_status)->toBeNull()
        ->and($observations[$throwingIdentity]->user_agent)->toBeNull()
        ->and(json_encode($observations[$throwingIdentity]->getAttributes()))->not->toContain('SECRET')
        ->and($scan->fresh()->status)->toBe('partial')
        ->and($scan->fresh()->failure_reason)->toBeNull();
    Sleep::assertSequence([Sleep::for(2)->seconds()]);
})->with(['first identity' => 'regular_user', 'second identity' => 'bot_simulated']);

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

test('persistence exception is not stored as a transport error', function () {
    $fetcher = orchestrationFetcher([fixtureResponse(), fixtureResponse()]);
    app()->instance(FixtureFetcher::class, $fetcher);
    $scan = Scan::factory()->create([
        'target_id' => Target::factory()->create(['is_active' => true]),
        'status' => 'queued', 'started_at' => null, 'finished_at' => null,
        'configuration' => ['mode' => 'fixture', 'request_delay_seconds' => 2],
    ]);

    Observation::creating(function (): void {
        throw new RuntimeException('Synthetic persistence failure');
    });
    try {
        app(FixtureScanOrchestrator::class)->run($scan->id);
    } finally {
        Observation::flushEventListeners();
    }

    expect($scan->fresh()->status)->toBe('failed')
        ->and($scan->fresh()->finished_at)->not->toBeNull()
        ->and($scan->fresh()->failure_reason)->toBe('Pemeriksaan fixture berhenti sebelum seluruh respons selesai.')
        ->and($fetcher->calls)->toHaveCount(1)
        ->and($scan->observations()->count())->toBe(0);
});

test('analysis failure does not report a completed scan', function () {
    Sleep::fake();
    $fetcher = orchestrationFetcher([fixtureResponse(), fixtureResponse()]);
    app()->instance(FixtureFetcher::class, $fetcher);
    Observation::updating(function (Observation $observation): void {
        if (array_key_exists('analysis_status', $observation->getDirty())) {
            throw new RuntimeException('synthetic analysis failure');
        }
    });
    $scan = Scan::factory()->create([
        'target_id' => Target::factory()->create(['is_active' => true]),
        'status' => 'queued', 'started_at' => null, 'finished_at' => null,
        'configuration' => ['mode' => 'fixture', 'request_delay_seconds' => 2],
    ]);

    try {
        app(FixtureScanOrchestrator::class)->run($scan->id);
    } finally {
        Observation::flushEventListeners();
    }

    expect($scan->fresh()->status)->toBe('partial')
        ->and($scan->fresh()->failure_reason)->toBe('Pemeriksaan fixture berhenti sebelum seluruh respons selesai.')
        ->and($scan->observations()->count())->toBe(2);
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
