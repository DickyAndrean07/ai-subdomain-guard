<?php

declare(strict_types=1);

namespace App\Scanning;

use App\Jobs\RunFixtureScan;
use App\Models\Scan;
use App\Models\Target;
use App\Models\User;
use DomainException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Throwable;

final class FixtureScanDispatcher
{
    public function dispatch(Target $target, ?User $actor, string $trigger): Scan
    {
        app(DatasetGuard::class)->assertMode('fixture');
        if (! in_array($trigger, ['manual', 'scheduled'], true)) {
            throw new DomainException('Pemicu scan tidak valid.');
        }

        try {
            return DB::transaction(function () use ($target, $actor, $trigger): Scan {
                if (! Target::query()->whereKey($target->id)->where('is_active', true)->exists()) {
                    throw new DomainException('Target harus aktif sebelum scan fixture dijadwalkan.');
                }

                $scan = Scan::query()->create([
                    'target_id' => $target->id,
                    'trigger' => $trigger,
                    'user_id' => $actor?->id,
                    'status' => 'queued',
                    'checker_version' => 'fixture-orchestrator-1.0.0',
                    'configuration' => [
                        'mode' => 'fixture',
                        'request_delay_seconds' => 2,
                    ],
                ]);

                DB::afterCommit(function () use ($scan): void {
                    try {
                        RunFixtureScan::dispatch($scan->id)->onQueue('scans');
                    } catch (Throwable $exception) {
                        Scan::query()->whereKey($scan->id)->where('status', 'queued')->update([
                            'status' => 'failed',
                            'finished_at' => now()->utc(),
                            'failure_reason' => 'Scan fixture gagal dimasukkan ke antrean.',
                        ]);

                        throw $exception;
                    }
                });

                return $scan;
            });
        } catch (UniqueConstraintViolationException $exception) {
            if (Scan::query()->where('target_id', $target->id)->whereIn('status', ['queued', 'running'])->exists()) {
                throw new DomainException('Target sudah memiliki scan yang sedang antre atau berjalan.', previous: $exception);
            }

            throw $exception;
        }
    }
}
