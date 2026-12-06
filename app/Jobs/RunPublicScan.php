<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Models\AvailabilityCheck;
use App\Models\Scan;
use App\Scanning\PublicScanRunner;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Schema;
use Throwable;

final class RunPublicScan implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 60;

    public bool $failOnTimeout = true;

    public function __construct(public int $scanId)
    {
        $this->afterCommit();
    }

    public function handle(PublicScanRunner $runner): void
    {
        $runner->runQueued($this->scanId);
    }

    public function failed(?Throwable $exception): void
    {
        Scan::query()->whereKey($this->scanId)->whereIn('status', ['queued', 'running'])->update([
            'status' => 'failed',
            'finished_at' => now()->utc(),
            'failure_reason' => 'Worker gagal menyelesaikan scan publik.',
        ]);

        if (Schema::hasTable('availability_checks') && Schema::hasColumn('availability_checks', 'scan_id')) {
            AvailabilityCheck::query()
                ->where('scan_id', $this->scanId)
                ->whereIn('status', ['queued', 'running'])
                ->update([
                    'status' => 'failed',
                    'classification' => 'inconclusive',
                    'finished_at' => now()->utc(),
                    'reason' => 'Worker gagal menyelesaikan pemeriksaan terpadu.',
                ]);
        }
    }
}
