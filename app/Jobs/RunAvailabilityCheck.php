<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Health\AvailabilityCheckRunner;
use App\Models\AvailabilityCheck;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

final class RunAvailabilityCheck implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 60;

    public bool $failOnTimeout = true;

    public function __construct(public int $checkId)
    {
        $this->afterCommit();
    }

    public function handle(AvailabilityCheckRunner $runner): void
    {
        $runner->runQueued($this->checkId);
    }

    public function failed(?Throwable $exception): void
    {
        AvailabilityCheck::query()->whereKey($this->checkId)->whereIn('status', ['queued', 'running'])->update([
            'status' => 'failed',
            'classification' => 'inconclusive',
            'finished_at' => now()->utc(),
            'reason' => 'Worker gagal menyelesaikan pemeriksaan ketersediaan.',
        ]);
    }
}
