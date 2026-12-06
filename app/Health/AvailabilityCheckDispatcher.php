<?php

declare(strict_types=1);

namespace App\Health;

use App\Jobs\RunAvailabilityCheck;
use App\Models\AvailabilityCheck;
use App\Models\Target;
use App\Models\User;
use App\Network\TargetEntryPolicy;
use App\Scanning\DatasetGuard;
use App\Scanning\PublicPilotGate;
use DomainException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Throwable;

final class AvailabilityCheckDispatcher
{
    public function __construct(
        private readonly PublicPilotGate $gate,
        private readonly DatasetGuard $dataset,
    ) {}

    public function dispatch(Target $target, ?User $actor, string $trigger = 'manual', ?string $path = null): AvailabilityCheck
    {
        $this->dataset->assertMode('public');

        if ($trigger !== 'manual') {
            throw new DomainException('Pemeriksaan ketersediaan publik hanya mendukung pemicu manual.');
        }

        $targetPath = $path !== null
            ? (new TargetEntryPolicy)->assertValidPath(trim($path))
            : $target->normalizedPath();

        $registeredPaths = array_column($target->registeredPages(), 'path');
        if (! in_array($targetPath, $registeredPaths, true)) {
            throw new DomainException('Path yang diminta belum terdaftar pada target ini.');
        }

        $snapshot = $this->gate->assertReadyAndSnapshot($target->host, $targetPath);
        $activeSession = $snapshot['active_session'];
        $targetUrl = 'https://'.$target->host.$targetPath;

        try {
            return DB::transaction(function () use ($target, $actor, $trigger, $activeSession, $targetPath, $targetUrl): AvailabilityCheck {
                if (! Target::query()->whereKey($target->id)->where('is_active', true)->exists()) {
                    throw new DomainException('Target harus aktif sebelum pemeriksaan ketersediaan dijadwalkan.');
                }

                $check = AvailabilityCheck::query()->create([
                    'target_id' => $target->id,
                    'target_path' => $targetPath,
                    'target_url' => $targetUrl,
                    'user_id' => $actor?->id,
                    'public_session_id' => $activeSession?->id,
                    'trigger' => $trigger,
                    'status' => 'queued',
                    'attempt_count' => 0,
                    'max_attempts' => AvailabilityCheck::MAX_ATTEMPTS,
                    'recheck_performed' => false,
                    'threshold_reached' => false,
                    'checker_version' => 'availability-1.0.0',
                ]);

                DB::afterCommit(function () use ($check): void {
                    try {
                        RunAvailabilityCheck::dispatch($check->id)->onQueue('scans');
                    } catch (Throwable $exception) {
                        AvailabilityCheck::query()->whereKey($check->id)->where('status', 'queued')->update([
                            'status' => 'failed',
                            'classification' => 'inconclusive',
                            'finished_at' => now()->utc(),
                            'reason' => 'Pemeriksaan ketersediaan gagal dimasukkan ke antrean.',
                        ]);

                        throw $exception;
                    }
                });

                return $check;
            });
        } catch (UniqueConstraintViolationException $exception) {
            if (AvailabilityCheck::query()
                ->where('target_id', $target->id)
                ->where('target_path', $targetPath)
                ->whereIn('status', ['queued', 'running'])
                ->exists()) {
                throw new DomainException('Halaman ini sudah memiliki pemeriksaan ketersediaan yang sedang antre atau berjalan.', previous: $exception);
            }

            throw $exception;
        }
    }
}
