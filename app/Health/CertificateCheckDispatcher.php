<?php

declare(strict_types=1);

namespace App\Health;

use App\Jobs\RunCertificateCheck;
use App\Models\CertificateCheck;
use App\Models\Target;
use App\Models\User;
use App\Scanning\DatasetGuard;
use App\Scanning\PublicPilotGate;
use DomainException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Throwable;

final class CertificateCheckDispatcher
{
    public function __construct(
        private readonly PublicPilotGate $gate,
        private readonly DatasetGuard $dataset,
    ) {}

    public function dispatch(Target $target, ?User $actor, string $trigger = 'manual'): CertificateCheck
    {
        $this->dataset->assertMode('public');

        if ($trigger !== 'manual') {
            throw new DomainException('Pemeriksaan sertifikat TLS publik hanya mendukung pemicu manual.');
        }

        $snapshot = $this->gate->assertReadyAndSnapshot($target->host, '/');
        $activeSession = $snapshot['active_session'];

        try {
            return DB::transaction(function () use ($target, $actor, $trigger, $activeSession): CertificateCheck {
                if (! Target::query()->whereKey($target->id)->where('is_active', true)->exists()) {
                    throw new DomainException('Target harus aktif sebelum pemeriksaan sertifikat TLS dijadwalkan.');
                }

                $check = CertificateCheck::query()->create([
                    'target_id' => $target->id,
                    'host_snapshot' => $target->host,
                    'user_id' => $actor?->id,
                    'public_session_id' => $activeSession?->id,
                    'trigger' => $trigger,
                    'status' => 'queued',
                    'warning_threshold_days' => CertificateCheck::EXPIRING_SOON_THRESHOLD_DAYS,
                    'checker_version' => 'tls-cert-1.0.0',
                ]);

                DB::afterCommit(function () use ($check): void {
                    try {
                        RunCertificateCheck::dispatch($check->id)->onQueue('scans');
                    } catch (Throwable $exception) {
                        CertificateCheck::query()->whereKey($check->id)->where('status', 'queued')->update([
                            'status' => 'failed',
                            'classification' => 'inconclusive',
                            'finished_at' => now()->utc(),
                            'reason' => 'Pemeriksaan sertifikat TLS gagal dimasukkan ke antrean.',
                        ]);

                        throw $exception;
                    }
                });

                return $check;
            });
        } catch (UniqueConstraintViolationException $exception) {
            if (CertificateCheck::query()
                ->where('target_id', $target->id)
                ->whereIn('status', ['queued', 'running'])
                ->exists()) {
                throw new DomainException('Target ini sudah memiliki pemeriksaan sertifikat TLS yang sedang antre atau berjalan.', previous: $exception);
            }

            throw $exception;
        }
    }
}
