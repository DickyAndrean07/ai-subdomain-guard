<?php

declare(strict_types=1);

use App\Exceptions\FindingReviewConflict;
use App\Models\Finding;
use App\Models\FindingOccurrence;
use App\Models\ReviewEvent;
use App\Models\Scan;
use App\Models\Target;
use App\Models\User;
use App\Network\ObservationWriter;
use App\Scanning\FindingReviewService;
use App\Scanning\FindingSynchronizer;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

test('review_events rejects UPDATE and DELETE at both Eloquent model layer and SQLite trigger layer', function () {
    $actor = User::factory()->create();
    $finding = Finding::factory()->create([
        'review_status' => 'needs_review',
        'review_version' => 0,
    ]);

    $event = app(FindingReviewService::class)->transition(
        $finding,
        'confirmed',
        'Terverifikasi manual oleh operator.',
        $actor,
    );

    // 1. Model-layer protection
    expect(fn () => $event->update(['note' => 'Diubah lewat Eloquent']))
        ->toThrow(DomainException::class, 'append-only');
    expect(fn () => $event->delete())
        ->toThrow(DomainException::class, 'append-only');

    // 2. Database trigger protection via raw SQL
    expect(fn () => DB::statement('UPDATE review_events SET note = ? WHERE id = ?', ['Diubah via SQL', $event->id]))
        ->toThrow(QueryException::class, 'append-only');
    expect(fn () => DB::statement('DELETE FROM review_events WHERE id = ?', [$event->id]))
        ->toThrow(QueryException::class, 'append-only');

    // Original row remains intact
    $persisted = ReviewEvent::query()->findOrFail($event->id);
    expect($persisted->note)->toBe('Terverifikasi manual oleh operator.');
});

test('optimistic locking allows exactly one of two concurrent actors holding the same review_version', function () {
    $actorA = User::factory()->create();
    $actorB = User::factory()->create();
    $finding = Finding::factory()->create([
        'review_status' => 'needs_review',
        'review_version' => 0,
    ]);

    // Both operators load stale snapshots at review_version = 0
    $snapshotA = Finding::query()->findOrFail($finding->id);
    $snapshotB = Finding::query()->findOrFail($finding->id);

    $service = app(FindingReviewService::class);
    $eventA = $service->transition($snapshotA, 'confirmed', 'Operator A mengonfirmasi indikasi.', $actorA);

    expect($eventA->to_status)->toBe('confirmed')
        ->and($finding->fresh()->review_version)->toBe(1)
        ->and($finding->fresh()->review_status)->toBe('confirmed');

    // Actor B attempts to write against stale review_version = 0
    expect(fn () => $service->transition($snapshotB, 'dismissed', 'Operator B menolak indikasi.', $actorB))
        ->toThrow(FindingReviewConflict::class);

    // Exactly 1 review event recorded; no lost update
    expect(ReviewEvent::query()->where('finding_id', $finding->id)->count())->toBe(1)
        ->and($finding->fresh()->review_status)->toBe('confirmed')
        ->and($finding->fresh()->review_version)->toBe(1);
});

test('three identical scans produce exactly one finding with three occurrences and preserve multi-observation linkage', function () {
    $target = Target::factory()->create(['is_active' => true, 'path' => '/']);
    $spamHtml = '<!doctype html><html lang="id"><head><title>Promo Slot</title></head><body><p>Daftar sekarang situs slot gacor maxwin bonus deposit pasti bayar.</p></body></html>';
    $response = [
        'status' => 200,
        'body' => $spamHtml,
        'truncated' => false,
        'error' => null,
        'user_agent' => 'Subdomain-Guard/2.0 (regular visitor)',
        'location' => null,
        'content_type' => 'text/html; charset=utf-8',
        'raw_content_type' => 'text/html; charset=utf-8',
    ];

    for ($i = 1; $i <= 3; $i++) {
        $scan = Scan::factory()->create([
            'target_id' => $target->id,
            'target_path' => '/',
            'status' => 'completed',
            'finished_at' => now()->utc()->addMinutes($i),
            'configuration' => ['mode' => 'fixture', 'target_path' => '/'],
        ]);

        app(ObservationWriter::class)->write($scan, 'regular_user', 'https://example.test/', $response, now()->utc(), hrtime(true));
        app(ObservationWriter::class)->write($scan, 'bot_simulated', 'https://example.test/', [
            ...$response,
            'user_agent' => 'Subdomain-Guard/2.0 (Googlebot UA probe; not Googlebot)',
        ], now()->utc(), hrtime(true));

        app(FindingSynchronizer::class)->analyze($scan);
    }

    expect(Finding::query()->where('target_id', $target->id)->count())->toBe(1);

    $finding = Finding::query()->where('target_id', $target->id)->firstOrFail();
    $occurrences = FindingOccurrence::query()->where('finding_id', $finding->id)->get();

    expect($occurrences)->toHaveCount(3);
    foreach ($occurrences as $occ) {
        expect($occ->observation_ids)->toBeArray()->toHaveCount(2);
    }
});

test('foreign key RESTRICT prevents deleting targets with findings or findings with review events while archiving preserves history', function () {
    $actor = User::factory()->create();
    $target = Target::factory()->create(['is_active' => true]);
    $finding = Finding::factory()->create([
        'target_id' => $target->id,
        'review_status' => 'needs_review',
        'review_version' => 0,
    ]);
    $event = app(FindingReviewService::class)->transition($finding, 'confirmed', 'Audit trail check.', $actor);

    // Archiving target preserves all findings and review events
    $target->update(['is_active' => false]);
    expect(Finding::query()->whereKey($finding->id)->exists())->toBeTrue()
        ->and(ReviewEvent::query()->whereKey($event->id)->exists())->toBeTrue();

    // Direct deletion of target with findings is blocked by FK RESTRICT
    expect(fn () => DB::statement('DELETE FROM targets WHERE id = ?', [$target->id]))
        ->toThrow(QueryException::class);

    // Direct deletion of finding with review events is blocked by FK RESTRICT
    expect(fn () => DB::statement('DELETE FROM findings WHERE id = ?', [$finding->id]))
        ->toThrow(QueryException::class);
});
