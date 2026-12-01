<?php

declare(strict_types=1);

namespace App\Scanning;

use App\Exceptions\FindingReviewConflict;
use App\Models\Finding;
use App\Models\ReviewEvent;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

final class FindingReviewService
{
    /** @var array<string, list<string>> */
    private const TRANSITIONS = [
        'needs_review' => ['confirmed', 'dismissed'],
        'confirmed' => ['resolved', 'needs_review'],
        'dismissed' => ['needs_review'],
        'resolved' => ['needs_review'],
    ];

    public function transition(Finding $finding, string $toStatus, string $note, User $actor): ReviewEvent
    {
        $fromStatus = (string) $finding->getAttribute('review_status');
        $expectedVersion = (int) $finding->getAttribute('review_version');
        $note = trim($note);

        if ($note === '') {
            throw new \InvalidArgumentException('Alasan review wajib diisi.');
        }
        if (! in_array($toStatus, self::TRANSITIONS[$fromStatus] ?? [], true)) {
            throw new \InvalidArgumentException('Transisi status review tidak diizinkan.');
        }

        return DB::transaction(function () use ($finding, $fromStatus, $expectedVersion, $toStatus, $note, $actor): ReviewEvent {
            $now = now()->utc();
            try {
                $affected = Finding::query()
                    ->whereKey($finding->getKey())
                    ->where('review_status', $fromStatus)
                    ->where('review_version', $expectedVersion)
                    ->update([
                        'review_status' => $toStatus,
                        'review_version' => $expectedVersion + 1,
                        'updated_at' => $now,
                    ]);
            } catch (QueryException $exception) {
                if ($this->isSqliteConflict($exception)) {
                    throw new FindingReviewConflict('Review bentrok dengan perubahan lain.', previous: $exception);
                }

                throw $exception;
            }

            if ($affected !== 1) {
                throw new FindingReviewConflict('Review sudah berubah oleh operator lain. Muat ulang sebelum mencoba lagi.');
            }

            return ReviewEvent::query()->create([
                'finding_id' => $finding->getKey(),
                'actor_id' => $actor->getKey(),
                'actor_identifier' => 'operator:'.$actor->getKey(),
                'from_status' => $fromStatus,
                'to_status' => $toStatus,
                'note' => $note,
                'created_at' => $now,
            ]);
        });
    }

    private function isSqliteConflict(QueryException $exception): bool
    {
        $message = strtolower($exception->getMessage());

        return str_contains($message, 'database is locked')
            || str_contains($message, 'database table is locked')
            || str_contains($message, 'database is busy');
    }
}
