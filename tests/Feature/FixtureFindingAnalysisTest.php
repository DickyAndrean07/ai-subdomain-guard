<?php

use App\Models\Finding;
use App\Models\Scan;
use App\Models\Target;
use App\Network\FixtureFetcher;
use App\Scanning\FixtureScanOrchestrator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Sleep;

uses(RefreshDatabase::class);

function analysisFixtureFetcher(string $path): FixtureFetcher
{
    return new class($path) implements FixtureFetcher
    {
        public function __construct(private string $path) {}

        public function url(): string
        {
            return 'http://127.0.0.1:18987'.$this->path;
        }

        public function fetch(string $mode, string $url, string $identity): array
        {
            $signal = '<!doctype html><html><head><title>Fixture</title></head><body>PROMOSI SINTETIS: daftar dan deposit untuk taruhan judi online, bonus kemenangan.</body></html>';
            $education = '<!doctype html><html><head><title>Berita edukasi sintetis</title></head><body>Berita edukasi sintetis: petugas mengingatkan masyarakat tentang bahaya judi online dan penipuan deposit.</body></html>';
            $normal = '<!doctype html><html><head><title>Layanan</title></head><body>Informasi layanan publik sintetis.</body></html>';

            $body = match ($this->path) {
                '/signal-both' => $signal,
                '/signal-bot' => $identity === 'bot_simulated' ? $signal : $normal,
                '/signal-user' => $identity === 'regular_user' ? $signal : $normal,
                '/education' => $education,
                default => $normal,
            };

            return [
                'status' => 200,
                'body' => $body,
                'truncated' => false,
                'error' => null,
                'user_agent' => 'fixture-'.$identity,
                'location' => null,
                'content_type' => 'text/html; charset=utf-8',
            ];
        }
    };
}

function analysisScan(string $path): Scan
{
    return Scan::factory()->create([
        'target_id' => Target::factory()->create(['is_active' => true]),
        'status' => 'queued',
        'started_at' => null,
        'finished_at' => null,
        'configuration' => ['mode' => 'fixture', 'request_delay_seconds' => 2],
    ]);
}

test('analyzes each response and keeps a single finding for signals on both identities', function () {
    Sleep::fake();
    $scan = analysisScan('/signal-both');
    app()->instance(FixtureFetcher::class, analysisFixtureFetcher('/signal-both'));

    app(FixtureScanOrchestrator::class)->run($scan->id);

    expect($scan->observations()->where('analysis_status', 'suspicious_content')->count())->toBe(2)
        ->and($scan->observations()->whereNotNull('analysis_reason')->count())->toBe(2)
        ->and(Finding::query()->count())->toBe(1)
        ->and($scan->occurrences()->count())->toBe(1)
        ->and($scan->occurrences()->first()->evidence_snippet)->toContain('regular_user')
        ->and($scan->occurrences()->first()->evidence_snippet)->toContain('bot_simulated');
});

test('one-identity signal is retained as one finding and benign response is no_signal', function () {
    Sleep::fake();
    $scan = analysisScan('/signal-bot');
    app()->instance(FixtureFetcher::class, analysisFixtureFetcher('/signal-bot'));

    app(FixtureScanOrchestrator::class)->run($scan->id);

    expect($scan->observations()->where('identity', 'bot_simulated')->value('analysis_status'))->toBe('suspicious_content')
        ->and($scan->observations()->where('identity', 'regular_user')->value('analysis_status'))->toBe('no_signal')
        ->and(Finding::query()->count())->toBe(1)
        ->and($scan->occurrences()->count())->toBe(1);
});

test('educational fixture is no_signal and does not create a finding', function () {
    Sleep::fake();
    $scan = analysisScan('/education');
    app()->instance(FixtureFetcher::class, analysisFixtureFetcher('/education'));

    app(FixtureScanOrchestrator::class)->run($scan->id);

    expect($scan->observations()->pluck('analysis_status')->all())->toBe(['no_signal', 'no_signal'])
        ->and(Finding::query()->count())->toBe(0);
});

test('no-signal retry does not resolve an existing finding and repeated signal gets one new occurrence', function () {
    Sleep::fake();
    $target = Target::factory()->create(['is_active' => true]);
    $first = analysisScan('/signal-both');
    $first->update(['target_id' => $target->id]);
    app()->instance(FixtureFetcher::class, analysisFixtureFetcher('/signal-both'));
    app(FixtureScanOrchestrator::class)->run($first->id);

    $retry = Scan::factory()->create([
        'target_id' => $target->id,
        'status' => 'queued',
        'started_at' => null,
        'finished_at' => null,
        'configuration' => ['mode' => 'fixture', 'request_delay_seconds' => 2],
    ]);
    app()->instance(FixtureFetcher::class, analysisFixtureFetcher('/education'));
    app(FixtureScanOrchestrator::class)->run($retry->id);

    expect(Finding::query()->first()->review_status)->toBe('needs_review')
        ->and(Finding::query()->first()->occurrences()->count())->toBe(1);

    $third = Scan::factory()->create([
        'target_id' => $target->id,
        'status' => 'queued',
        'started_at' => null,
        'finished_at' => null,
        'configuration' => ['mode' => 'fixture', 'request_delay_seconds' => 2],
    ]);
    app()->instance(FixtureFetcher::class, analysisFixtureFetcher('/signal-both'));
    app(FixtureScanOrchestrator::class)->run($third->id);

    expect(Finding::query()->count())->toBe(1)
        ->and(Finding::query()->first()->occurrences()->count())->toBe(2);
});
