<?php

use App\Exceptions\FindingReviewConflict;
use App\Models\Finding;
use App\Models\FindingOccurrence;
use App\Models\ReviewEvent;
use App\Models\Scan;
use App\Models\User;
use App\Scanning\FindingReviewService;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\Process\Process;

function withReviewFileDatabase(Closure $callback): mixed
{
    $path = tempnam(sys_get_temp_dir(), 'finding-review-');
    expect($path)->not->toBeFalse();
    $original = DB::getDefaultConnection();
    config()->set('database.connections.review_file', [
        'driver' => 'sqlite',
        'database' => $path,
        'prefix' => '',
        'foreign_key_constraints' => true,
        'busy_timeout' => 100,
    ]);
    DB::purge('review_file');
    DB::setDefaultConnection('review_file');

    try {
        Artisan::call('migrate', ['--database' => 'review_file', '--force' => true, '--no-interaction' => true]);

        return $callback($path);
    } finally {
        DB::disconnect('review_file');
        DB::setDefaultConnection($original);
        DB::purge('review_file');
        foreach ([$path, $path.'-journal', $path.'-shm', $path.'-wal'] as $file) {
            if (is_file($file)) {
                unlink($file);
            }
        }
    }
}

test('operator can review and reopen a finding with an immutable audit event', function () {
    $actor = User::factory()->create(['name' => 'Reviewer']);
    $finding = Finding::factory()->create(['review_status' => 'needs_review', 'review_version' => 0]);

    $confirmed = app(FindingReviewService::class)->transition($finding, 'confirmed', 'Promosi terkonfirmasi pada evidence. ', $actor);
    $finding->refresh();
    $reopened = app(FindingReviewService::class)->transition($finding, 'needs_review', 'Perlu ditinjau ulang.', $actor);
    $finding->refresh();

    expect($confirmed->from_status)->toBe('needs_review')
        ->and($confirmed->to_status)->toBe('confirmed')
        ->and($confirmed->actor_id)->toBe($actor->id)
        ->and($confirmed->actor_identifier)->toBe('operator:'.$actor->id)
        ->and($confirmed->created_at)->not->toBeNull()
        ->and($reopened->from_status)->toBe('confirmed')
        ->and($reopened->to_status)->toBe('needs_review')
        ->and($finding->review_status)->toBe('needs_review')
        ->and($finding->review_version)->toBe(2)
        ->and($finding->reviewEvents()->count())->toBe(2);
});

test('invalid transitions and blank reasons are rejected without events', function () {
    $actor = User::factory()->create();
    $finding = Finding::factory()->create(['review_status' => 'needs_review', 'review_version' => 0]);

    expect(fn () => app(FindingReviewService::class)->transition($finding, 'resolved', 'Tidak boleh langsung selesai.', $actor))
        ->toThrow(InvalidArgumentException::class)
        ->and(fn () => app(FindingReviewService::class)->transition($finding, 'confirmed', '   ', $actor))
        ->toThrow(InvalidArgumentException::class)
        ->and($finding->reviewEvents()->count())->toBe(0);
});

test('guest cannot review and request fields cannot spoof actor, timestamp, or version', function () {
    $actor = User::factory()->create();
    $finding = Finding::factory()->create(['review_status' => 'needs_review', 'review_version' => 0]);

    $this->post(route('findings.review', $finding), [
        'to_status' => 'confirmed',
        'note' => 'Guest tidak boleh.',
    ])->assertRedirect('/login');

    $response = $this->actingAs($actor)->post(route('findings.review', $finding), [
        'to_status' => 'confirmed',
        'note' => '<script>window.__reviewExecuted=1</script>',
        'actor_id' => User::factory()->create()->id,
        'created_at' => '2000-01-01 00:00:00',
        'review_version' => 999,
    ]);

    $response->assertRedirect();
    $event = ReviewEvent::query()->sole();
    expect($event->actor_id)->toBe($actor->id)
        ->and($event->created_at->year)->toBeGreaterThan(2020)
        ->and($finding->fresh()->review_version)->toBe(1);

    $scan = Scan::factory()->create([
        'target_id' => $finding->target_id,
    ]);
    FindingOccurrence::factory()->create([
        'finding_id' => $finding->id,
        'scan_id' => $scan->id,
        'evidence_snippet' => 'Evidence review note.',
    ]);
    $detail = $this->actingAs($actor)->get(route('scans.show', $scan));
    $detail->assertStatus(200)
        ->assertSee('&lt;script&gt;window.__reviewExecuted=1&lt;/script&gt;', false)
        ->assertDontSee('<script>window.__reviewExecuted=1</script>', false);
});

test('deleting an operator preserves the event and nulls only its foreign key', function () {
    $actor = User::factory()->create();
    $finding = Finding::factory()->create();
    app(FindingReviewService::class)->transition($finding, 'confirmed', 'Dicatat.', $actor);

    $actor->delete();
    $event = ReviewEvent::query()->sole();

    expect($event->actor_id)->toBeNull()
        ->and($event->actor_identifier)->toBe('operator:'.$actor->id)
        ->and(ReviewEvent::query()->count())->toBe(1);
});

test('event failure rolls back the CAS without a partial audit event', function () {
    $actor = User::factory()->create();
    $finding = Finding::factory()->create(['review_status' => 'needs_review', 'review_version' => 0]);
    ReviewEvent::creating(function (): void {
        throw new RuntimeException('synthetic event persistence failure');
    });

    try {
        expect(fn () => app(FindingReviewService::class)->transition($finding, 'confirmed', 'Dicatat.', $actor))
            ->toThrow(RuntimeException::class, 'synthetic event persistence failure');
    } finally {
        ReviewEvent::flushEventListeners();
    }

    expect($finding->fresh()->review_status)->toBe('needs_review')
        ->and($finding->fresh()->review_version)->toBe(0)
        ->and(ReviewEvent::query()->count())->toBe(0);
});

test('two stale reviews on an application-migrated SQLite file allow only one CAS winner', function () {
    withReviewFileDatabase(function (): void {
        $actor = User::factory()->create();
        $finding = Finding::factory()->create(['review_status' => 'needs_review', 'review_version' => 0]);
        $firstSnapshot = Finding::query()->findOrFail($finding->id);
        $secondSnapshot = Finding::query()->findOrFail($finding->id);

        app(FindingReviewService::class)->transition($firstSnapshot, 'confirmed', 'Review pertama.', $actor);

        expect(fn () => app(FindingReviewService::class)->transition($secondSnapshot, 'dismissed', 'Review kedua.', $actor))
            ->toThrow(FindingReviewConflict::class);

        expect(Finding::query()->findOrFail($finding->id)->review_status)->toBe('confirmed')
            ->and(Finding::query()->findOrFail($finding->id)->review_version)->toBe(1)
            ->and(ReviewEvent::query()->count())->toBe(1)
            ->and(Schema::hasTable('review_events'))->toBeTrue();
    });
});

test('two concurrent review processes on an application-migrated SQLite file produce one CAS winner', function () {
    withReviewFileDatabase(function (string $path): void {
        $actor = User::factory()->create();
        $finding = Finding::factory()->create(['review_status' => 'needs_review', 'review_version' => 0]);
        $readyA = tempnam(sys_get_temp_dir(), 'review-ready-a-');
        $readyB = tempnam(sys_get_temp_dir(), 'review-ready-b-');
        $go = tempnam(sys_get_temp_dir(), 'review-go-');
        expect($readyA)->not->toBeFalse()
            ->and($readyB)->not->toBeFalse()
            ->and($go)->not->toBeFalse();
        unlink($readyA);
        unlink($readyB);
        unlink($go);
        $code = <<<'PHP'
        require $argv[1].'/vendor/autoload.php';
        $app = require $argv[1].'/bootstrap/app.php';
        $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
        $finding = App\Models\Finding::query()->findOrFail((int) $argv[2]);
        $actor = App\Models\User::query()->findOrFail((int) $argv[3]);
        touch($argv[5]);
        while (! is_file($argv[6])) {
            usleep(1000);
        }
        try {
            app(App\Scanning\FindingReviewService::class)->transition($finding, $argv[4], 'Concurrent review.', $actor);
            echo "won\n";
        } catch (App\Exceptions\FindingReviewConflict $exception) {
            echo "conflict\n";
        }
        PHP;
        $environment = [
            'APP_ENV' => 'testing',
            'APP_KEY' => 'base64:7e1NgnCKRf/RUP4MZXfg1ZGImO70PymjaxbzvuiNQMk=',
            'CACHE_STORE' => 'array',
            'DB_CONNECTION' => 'sqlite',
            'DB_DATABASE' => $path,
            'DB_URL' => false,
            'SESSION_DRIVER' => 'array',
        ];
        $processA = new Process([PHP_BINARY, '-r', $code, base_path(), (string) $finding->id, (string) $actor->id, 'confirmed', $readyA, $go], base_path(), $environment);
        $processB = new Process([PHP_BINARY, '-r', $code, base_path(), (string) $finding->id, (string) $actor->id, 'dismissed', $readyB, $go], base_path(), $environment);
        $processA->setTimeout(20);
        $processB->setTimeout(20);
        try {
            $processA->start();
            $processB->start();
            for ($attempt = 0; $attempt < 200 && (! is_file($readyA) || ! is_file($readyB)); $attempt++) {
                usleep(10000);
            }
            expect(is_file($readyA) && is_file($readyB))->toBeTrue();
            touch($go);
            $processA->wait();
            $processB->wait();
            $results = [trim($processA->getOutput()), trim($processB->getOutput())];
            sort($results);
            expect($results)->toBe(['conflict', 'won'])
                ->and($processA->getErrorOutput().$processB->getErrorOutput())->toBe('')
                ->and(Finding::query()->findOrFail($finding->id)->review_version)->toBe(1)
                ->and(ReviewEvent::query()->count())->toBe(1);
        } finally {
            $processA->stop();
            $processB->stop();
            foreach ([$readyA, $readyB, $go] as $file) {
                if (is_file($file)) {
                    unlink($file);
                }
            }
        }
    });
});
