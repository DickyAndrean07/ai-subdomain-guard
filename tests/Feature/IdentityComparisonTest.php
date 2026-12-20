<?php

declare(strict_types=1);

use App\Models\Finding;
use App\Models\Scan;
use App\Models\Target;
use App\Models\User;
use App\Network\FixtureFetcher;
use App\Scanning\FixtureScanOrchestrator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Sleep;

uses(RefreshDatabase::class);

function comparisonFixtureFetcher(string $path): FixtureFetcher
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
            $signal = '<!doctype html><html><head><title>Fixture sintetis</title></head><body>PROMOSI SINTETIS: daftar dan deposit untuk taruhan judi online, bonus kemenangan.</body></html>';
            $normal = '<!doctype html><html><head><title>Fixture sintetis</title></head><body>Layanan publik sintetis: informasi dan pengumuman.</body></html>';
            $variation = $identity === 'bot_simulated'
                ? '<!doctype html><html><head><title>Fixture sintetis</title></head><body>Layanan publik sintetis: informasi dan pengumuman. Tampilan indeks.</body></html>'
                : '<!doctype html><html><head><title>Fixture sintetis</title></head><body>Layanan publik sintetis: informasi dan pengumuman. Tampilan pengunjung.</body></html>';

            if ($this->path === '/partial-timeout' && $identity === 'bot_simulated') {
                return [
                    'status' => null,
                    'body' => '',
                    'truncated' => false,
                    'error' => 'timeout',
                    'user_agent' => 'fixture-'.$identity,
                    'location' => null,
                    'content_type' => null,
                ];
            }

            $body = match ($this->path) {
                '/signal-bot' => $identity === 'bot_simulated' ? $signal : $normal,
                '/signal-both' => $signal,
                '/variation' => $variation,
                '/partial-timeout' => $signal,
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

function runComparisonScan(Target $target, string $path): Scan
{
    $scan = Scan::factory()->create([
        'target_id' => $target->id,
        'status' => 'queued',
        'started_at' => null,
        'finished_at' => null,
        'configuration' => ['mode' => 'fixture', 'request_delay_seconds' => 2],
    ]);

    app()->instance(FixtureFetcher::class, comparisonFixtureFetcher($path));
    app(FixtureScanOrchestrator::class)->run($scan->id);

    return $scan->fresh();
}

test('signal-bot shows cloaking hint while keeping exact unchanged finding fingerprint', function () {
    Sleep::fake();
    $user = User::factory()->create();
    $target = Target::factory()->create(['is_active' => true]);

    $botScan = runComparisonScan($target, '/signal-bot');
    $findingAfterBot = Finding::query()->sole();
    $expectedFingerprint = hash('sha256', json_encode([
        'target_id' => $target->id,
        'target_path' => '/',
        'checker_type' => 'judol',
        'category' => 'suspicious_content',
        'signals' => ['gambling_transaction_cta', 'promotional_gambling_language'],
    ], JSON_THROW_ON_ERROR));

    expect($findingAfterBot->fingerprint)->toBe($expectedFingerprint)
        ->and($findingAfterBot->category)->toBe('suspicious_content')
        ->and($findingAfterBot->checker_type)->toBe('judol');

    $this->actingAs($user)
        ->get(route('scans.show', $botScan))
        ->assertOk()
        ->assertSee('Perbandingan antar-identitas (non-vonis)')
        ->assertSee('Petunjuk tinjauan: indikasi cloaking')
        ->assertSee('signal_asymmetry');

    $bothScan = runComparisonScan($target, '/signal-both');

    expect(Finding::query()->count())->toBe(1)
        ->and(Finding::query()->sole()->fingerprint)->toBe($expectedFingerprint)
        ->and(Finding::query()->sole()->occurrences()->count())->toBe(2);

    $this->actingAs($user)
        ->get(route('scans.show', $bothScan))
        ->assertOk()
        ->assertSee('Respons konsisten (sinyal pada kedua identitas)')
        ->assertDontSee('Petunjuk tinjauan: indikasi cloaking')
        ->assertDontSee('signal_asymmetry');
});

test('variation fixture remains no_signal with neutral response_difference and no cloaking hint', function () {
    Sleep::fake();
    $user = User::factory()->create();
    $target = Target::factory()->create(['is_active' => true]);

    $scan = runComparisonScan($target, '/variation');

    expect($scan->observations()->pluck('analysis_status')->all())->toBe(['no_signal', 'no_signal'])
        ->and(Finding::query()->count())->toBe(0);

    $this->actingAs($user)
        ->get(route('scans.show', $scan))
        ->assertOk()
        ->assertSee('Perbandingan antar-identitas (non-vonis)')
        ->assertSee('Perbedaan respons netral (response_difference)')
        ->assertSee('response_difference')
        ->assertDontSee('Petunjuk tinjauan: indikasi cloaking')
        ->assertDontSee('signal_asymmetry');
});

test('inconclusive observation prevents asymmetry conclusion on scan detail page', function () {
    Sleep::fake();
    $user = User::factory()->create();
    $target = Target::factory()->create(['is_active' => true]);

    $scan = runComparisonScan($target, '/partial-timeout');

    $this->actingAs($user)
        ->get(route('scans.show', $scan))
        ->assertOk()
        ->assertSee('Tidak dapat disimpulkan')
        ->assertDontSee('Petunjuk tinjauan: indikasi cloaking')
        ->assertDontSee('signal_asymmetry');
});
