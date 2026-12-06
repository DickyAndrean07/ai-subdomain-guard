<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Health\CertificateCheckRunner;
use App\Models\CertificateCheck;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

final class RunCertificateCheck implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 60;

    public bool $failOnTimeout = true;

    public function __construct(public int $checkId)
    {
        $this->afterCommit();
    }

    public function handle(CertificateCheckRunner $runner): void
    {
        $runner->runQueued($this->checkId);
    }

    public function failed(?Throwable $exception): void
    {
        CertificateCheck::query()->whereKey($this->checkId)->whereIn('status', ['queued', 'running'])->update([
            'status' => 'failed',
            'classification' => 'inconclusive',
            'finished_at' => now()->utc(),
            'reason' => 'Worker gagal menyelesaikan pemeriksaan sertifikat TLS.',
        ]);
    }
}
