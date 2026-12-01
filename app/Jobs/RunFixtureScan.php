<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Models\Scan;
use App\Scanning\FixtureScanOrchestrator;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

final class RunFixtureScan implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 45;

    public bool $failOnTimeout = true;

    public function __construct(public int $scanId)
    {
        $this->afterCommit();
    }

    public function handle(FixtureScanOrchestrator $orchestrator): void
    {
        $orchestrator->run($this->scanId);
    }

    public function failed(?Throwable $exception): void
    {
        Scan::query()->whereKey($this->scanId)->whereIn('status', ['queued', 'running'])->update([
            'status' => 'failed',
            'finished_at' => now()->utc(),
            'failure_reason' => 'Worker gagal menyelesaikan scan fixture.',
        ]);
    }
}
