<?php

declare(strict_types=1);

namespace App\Scanning;

use App\Jobs\RunCertificateCheck;
use App\Jobs\RunPublicScan;
use App\Models\AvailabilityCheck;
use App\Models\CertificateCheck;
use App\Models\Scan;
use App\Models\Target;
use App\Models\User;
use App\Network\TargetEntryPolicy;
use DomainException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Throwable;

final class PublicScanDispatcher
{
    public function __construct(
        private readonly PublicPilotGate $gate,
        private readonly DatasetGuard $dataset,
    ) {}

    public function dispatch(Target $target, ?User $actor, string $trigger = 'manual', ?string $path = null): Scan
    {
        $this->dataset->assertMode('public');

        if ($trigger !== 'manual') {
            throw new DomainException('Pemicu scan publik hanya mendukung pemicu manual.');
        }

        $targetPath = $path !== null
            ? (new TargetEntryPolicy)->assertValidPath(trim($path))
            : $target->normalizedPath();

        $registeredPaths = array_column($target->registeredPages(), 'path');
        if (! in_array($targetPath, $registeredPaths, true)) {
            throw new DomainException('Path yang diminta belum terdaftar pada target ini.');
        }

        $unifiedRunId = (string) Str::uuid();
        $certContext = $this->prepareCertificateForRun($target, $actor, $trigger, $unifiedRunId);

        $scan = $this->dispatchValidatedPath(
            $target,
            $actor,
            $trigger,
            $targetPath,
            $unifiedRunId,
            $certContext['check'],
        );

        if ($certContext['created'] && $certContext['check'] instanceof CertificateCheck) {
            $certCheck = $certContext['check'];
            $certCheck->update(['scan_id' => $scan->id]);
            $this->dispatchCertificateJob($certCheck);
        }

        return $scan;
    }

    /**
     * Queue one separate scan job (+ linked B03) per registered page on this target,
     * and AT MOST ONE hostname-level B04 certificate check for the entire batch.
     *
     * @return array{queued: list<Scan>, skipped_paths: list<string>, total_pages: int, certificate_check_id: int|null}
     */
    public function dispatchAllRegisteredPages(Target $target, ?User $actor, string $trigger = 'manual'): array
    {
        $this->dataset->assertMode('public');

        if ($trigger !== 'manual') {
            throw new DomainException('Pemicu scan publik hanya mendukung pemicu manual.');
        }

        $pages = $target->registeredPages();
        $unifiedRunId = (string) Str::uuid();
        $queued = [];
        $skippedPaths = [];
        $certContext = null;

        foreach ($pages as $page) {
            $pagePath = $page['path'];
            $this->gate->assertReady($target->host, $pagePath);

            if (Scan::query()
                ->where('target_id', $target->id)
                ->where('target_path', $pagePath)
                ->whereIn('status', ['queued', 'running'])
                ->exists()) {
                $skippedPaths[] = $pagePath;

                continue;
            }

            if ($certContext === null) {
                $certContext = $this->prepareCertificateForRun($target, $actor, $trigger, $unifiedRunId);
            }

            try {
                $queued[] = $this->dispatchValidatedPath(
                    $target,
                    $actor,
                    $trigger,
                    $pagePath,
                    $unifiedRunId,
                    $certContext['check'],
                );
            } catch (DomainException $exception) {
                if ($exception->getMessage() === 'Halaman ini sudah memiliki scan yang sedang antre atau berjalan.') {
                    $skippedPaths[] = $pagePath;

                    continue;
                }

                throw $exception;
            }
        }

        if ($queued === []) {
            if ($certContext !== null && $certContext['created'] && $certContext['check'] instanceof CertificateCheck) {
                $certContext['check']->update([
                    'status' => 'cancelled',
                    'classification' => 'inconclusive',
                    'finished_at' => now()->utc(),
                    'reason' => 'Tidak ada halaman yang berhasil diantrekan.',
                ]);
            }

            throw new DomainException('Semua halaman terdaftar pada target ini sedang antre atau berjalan.');
        }

        if ($certContext !== null && $certContext['created'] && $certContext['check'] instanceof CertificateCheck) {
            $certCheck = $certContext['check'];
            $certCheck->update(['scan_id' => $queued[0]->id]);
            $this->dispatchCertificateJob($certCheck);
        }

        return [
            'queued' => $queued,
            'skipped_paths' => $skippedPaths,
            'total_pages' => count($pages),
            'certificate_check_id' => $certContext['check']->id ?? null,
        ];
    }

    /**
     * Create (or link to an already-active) hostname-level B04 certificate check once per unified run.
     *
     * @return array{check: CertificateCheck|null, created: bool}
     */
    private function prepareCertificateForRun(Target $target, ?User $actor, string $trigger, string $unifiedRunId): array
    {
        if (! Schema::hasTable('certificate_checks') || ! Schema::hasColumn('certificate_checks', 'unified_run_id')) {
            return ['check' => null, 'created' => false];
        }

        $this->gate->assertReady($target->host, '/');
        if (! Target::query()->whereKey($target->id)->where('is_active', true)->exists()) {
            throw new DomainException('Target harus aktif sebelum scan publik dijadwalkan.');
        }

        $existingActive = CertificateCheck::query()
            ->where('target_id', $target->id)
            ->whereIn('status', ['queued', 'running'])
            ->latest('id')
            ->first();

        if ($existingActive instanceof CertificateCheck) {
            return ['check' => $existingActive, 'created' => false];
        }

        $activeSession = $this->gate->activeRiskAcceptedSession();

        try {
            $created = CertificateCheck::query()->create([
                'target_id' => $target->id,
                'unified_run_id' => $unifiedRunId,
                'host_snapshot' => $target->host,
                'user_id' => $actor?->id,
                'public_session_id' => $activeSession?->id,
                'trigger' => $trigger,
                'status' => 'queued',
                'warning_threshold_days' => CertificateCheck::EXPIRING_SOON_THRESHOLD_DAYS,
                'checker_version' => 'tls-cert-1.0.0',
            ]);

            return ['check' => $created, 'created' => true];
        } catch (UniqueConstraintViolationException) {
            $concurrent = CertificateCheck::query()
                ->where('target_id', $target->id)
                ->whereIn('status', ['queued', 'running'])
                ->latest('id')
                ->first();

            return ['check' => $concurrent, 'created' => false];
        }
    }

    private function dispatchCertificateJob(CertificateCheck $certCheck): void
    {
        try {
            RunCertificateCheck::dispatch($certCheck->id)->onQueue('scans');
        } catch (Throwable $exception) {
            CertificateCheck::query()->whereKey($certCheck->id)->where('status', 'queued')->update([
                'status' => 'failed',
                'classification' => 'inconclusive',
                'finished_at' => now()->utc(),
                'reason' => 'Pemeriksaan sertifikat TLS gagal dimasukkan ke antrean.',
            ]);

            throw $exception;
        }
    }

    private function dispatchValidatedPath(
        Target $target,
        ?User $actor,
        string $trigger,
        string $targetPath,
        string $unifiedRunId,
        ?CertificateCheck $certCheck,
    ): Scan {
        $targetUrl = 'https://'.$target->host.$targetPath;
        $this->gate->assertReady($target->host, $targetPath);

        $activeSession = $this->gate->activeRiskAcceptedSession();
        $approvedDomains = $this->gate->approvedDomains();
        $supportsUnifiedAvailability = Schema::hasTable('availability_checks')
            && Schema::hasColumn('availability_checks', 'scan_id');

        try {
            return DB::transaction(function () use (
                $target,
                $actor,
                $trigger,
                $activeSession,
                $approvedDomains,
                $targetPath,
                $targetUrl,
                $unifiedRunId,
                $certCheck,
                $supportsUnifiedAvailability,
            ): Scan {
                if (! Target::query()->whereKey($target->id)->where('is_active', true)->exists()) {
                    throw new DomainException('Target harus aktif sebelum scan publik dijadwalkan.');
                }

                $configuration = [
                    'mode' => 'public',
                    'unified_mode' => $supportsUnifiedAvailability || $certCheck instanceof CertificateCheck,
                    'unified_run_id' => $unifiedRunId,
                    'target_path' => $targetPath,
                    'target_url' => $targetUrl,
                    'public_session_id' => $activeSession?->id,
                    'scope_domains' => $approvedDomains,
                    'redirects' => false,
                    'max_bytes' => 2097152,
                    'connect_timeout' => 5,
                    'timeout' => 15,
                    'certificate_check_id' => $certCheck?->id,
                    'availability_check_id' => null,
                ];

                $scan = Scan::query()->create([
                    'target_id' => $target->id,
                    'target_path' => $targetPath,
                    'trigger' => $trigger,
                    'user_id' => $actor?->id,
                    'status' => 'queued',
                    'checker_version' => 'public-transport-1.0.0',
                    'configuration' => $configuration,
                ]);

                if ($supportsUnifiedAvailability) {
                    $existingAvail = AvailabilityCheck::query()
                        ->where('target_id', $target->id)
                        ->where('target_path', $targetPath)
                        ->whereIn('status', ['queued', 'running'])
                        ->latest('id')
                        ->first();

                    if ($existingAvail instanceof AvailabilityCheck) {
                        $configuration['availability_check_id'] = $existingAvail->id;
                    } else {
                        $avail = AvailabilityCheck::query()->create([
                            'target_id' => $target->id,
                            'scan_id' => $scan->id,
                            'unified_run_id' => $unifiedRunId,
                            'target_path' => $targetPath,
                            'target_url' => $targetUrl,
                            'user_id' => $actor?->id,
                            'public_session_id' => $activeSession?->id,
                            'trigger' => $trigger,
                            'status' => 'queued',
                            'attempt_count' => 0,
                            'max_attempts' => AvailabilityCheck::MAX_ATTEMPTS,
                            'recheck_performed' => false,
                            'reused_from_scan' => true,
                            'threshold_reached' => false,
                            'checker_version' => 'availability-1.0.0',
                        ]);
                        $configuration['availability_check_id'] = $avail->id;
                    }

                    $scan->update(['configuration' => $configuration]);
                }

                DB::afterCommit(function () use ($scan): void {
                    try {
                        RunPublicScan::dispatch($scan->id)->onQueue('scans');
                    } catch (Throwable $exception) {
                        Scan::query()->whereKey($scan->id)->where('status', 'queued')->update([
                            'status' => 'failed',
                            'finished_at' => now()->utc(),
                            'failure_reason' => 'Scan publik gagal dimasukkan ke antrean.',
                        ]);
                        if (Schema::hasTable('availability_checks') && Schema::hasColumn('availability_checks', 'scan_id')) {
                            AvailabilityCheck::query()
                                ->where('scan_id', $scan->id)
                                ->where('status', 'queued')
                                ->update([
                                    'status' => 'failed',
                                    'classification' => 'inconclusive',
                                    'finished_at' => now()->utc(),
                                    'reason' => 'Pemeriksaan terpadu gagal dimasukkan ke antrean.',
                                ]);
                        }

                        throw $exception;
                    }
                });

                return $scan;
            });
        } catch (UniqueConstraintViolationException $exception) {
            if (Scan::query()
                ->where('target_id', $target->id)
                ->where('target_path', $targetPath)
                ->whereIn('status', ['queued', 'running'])
                ->exists()) {
                throw new DomainException('Halaman ini sudah memiliki scan yang sedang antre atau berjalan.', previous: $exception);
            }

            throw $exception;
        }
    }
}
