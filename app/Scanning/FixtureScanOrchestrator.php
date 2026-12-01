<?php

declare(strict_types=1);

namespace App\Scanning;

use App\Models\Scan;
use App\Network\FixtureObservationRecorder;
use Illuminate\Support\Facades\DB;
use Throwable;

final class FixtureScanOrchestrator
{
    public function __construct(
        private FixtureObservationRecorder $recorder,
        private ?FindingSynchronizer $findingSynchronizer = null,
    ) {}

    public function run(int $scanId): void
    {
        $claimed = DB::transaction(function () use ($scanId): bool {
            $scan = Scan::query()->findOrFail($scanId);
            if ($scan->status !== 'queued') {
                return false;
            }

            if (! $scan->target()->where('is_active', true)->exists()) {
                Scan::query()->whereKey($scanId)->where('status', 'queued')->update([
                    'status' => 'cancelled',
                    'finished_at' => now()->utc(),
                    'failure_reason' => 'Target dinonaktifkan sebelum scan fixture diproses.',
                ]);

                return false;
            }

            return Scan::query()->whereKey($scanId)->where('status', 'queued')->update([
                'status' => 'running',
                'started_at' => now()->utc(),
                'failure_reason' => null,
            ]) === 1;
        });

        if (! $claimed) {
            return;
        }

        $scan = Scan::query()->findOrFail($scanId);
        try {
            $this->recorder->record($scan);
            ($this->findingSynchronizer ?? app(FindingSynchronizer::class))->analyze($scan->fresh());
            $this->finish($scan, null);
        } catch (Throwable) {
            $this->finish($scan, 'Pemeriksaan fixture berhenti sebelum seluruh respons selesai.');
        }
    }

    private function finish(Scan $scan, ?string $failureReason): void
    {
        $successful = $scan->observations()->whereNull('error_type')->count();
        $total = $scan->observations()->count();
        $status = $failureReason !== null
            ? ($successful > 0 ? 'partial' : 'failed')
            : ($successful === 2 && $total === 2
            ? 'completed'
            : ($successful > 0 ? 'partial' : 'failed'));

        Scan::query()->whereKey($scan->id)->where('status', 'running')->update([
            'status' => $status,
            'finished_at' => now()->utc(),
            'failure_reason' => $failureReason ?? ($status === 'failed' ? 'Kedua respons fixture gagal diambil.' : null),
        ]);
    }
}
