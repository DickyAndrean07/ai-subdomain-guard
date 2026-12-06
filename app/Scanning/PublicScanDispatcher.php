<?php

declare(strict_types=1);

namespace App\Scanning;

use App\Jobs\RunCertificateCheck;
use App\Jobs\RunPublicScan;
use App\Models\AvailabilityCheck;
use App\Models\CertificateCheck;
use App\Models\PublicScanSession;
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
    ) {}

    public function dispatch(Target $target, ?User $actor, string $trigger = 'manual', ?string $path = null): Scan
    {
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

        // Single gate + dataset + ACL check per request (avoids spawning redundant OS ACL checks).
        $snapshot = $this->gate->assertReadyAndSnapshot($target->host, $targetPath);
        $unifiedRunId = (string) Str::uuid();

        return $this->dispatchBatchAtomic(
            $target,
            $actor,
            $trigger,
            [$targetPath],
            $unifiedRunId,
            $snapshot['active_session'],
            $snapshot['approved_domains'],
            singlePageMode: true,
        )['queued'][0];
    }

    /**
     * Queue one separate scan job (+ linked B03) per registered page on this target,
     * and AT MOST ONE hostname-level B04 certificate check for the entire batch.
     *
     * @return array{queued: list<Scan>, skipped_paths: list<string>, total_pages: int, certificate_check_id: int|null}
     */
    public function dispatchAllRegisteredPages(Target $target, ?User $actor, string $trigger = 'manual'): array
    {
        if ($trigger !== 'manual') {
            throw new DomainException('Pemicu scan publik hanya mendukung pemicu manual.');
        }

        $pages = $target->registeredPages();
        $paths = array_column($pages, 'path');
        $policy = new TargetEntryPolicy;
        foreach ($paths as $pagePath) {
            $policy->assertValidPath($pagePath);
        }

        // Single gate + dataset + ACL check for the entire batch (every page shares the same host).
        $snapshot = $this->gate->assertReadyAndSnapshot($target->host, $paths[0] ?? '/');
        $unifiedRunId = (string) Str::uuid();

        $result = $this->dispatchBatchAtomic(
            $target,
            $actor,
            $trigger,
            $paths,
            $unifiedRunId,
            $snapshot['active_session'],
            $snapshot['approved_domains'],
            singlePageMode: false,
        );

        return [
            'queued' => $result['queued'],
            'skipped_paths' => $result['skipped_paths'],
            'total_pages' => count($pages),
            'certificate_check_id' => $result['certificate_check_id'],
        ];
    }

    /**
     * Queue Scan Terpadu (judol + B03 per registered page, B04 once per hostname) for an active target
     * under an already-validated trigger='scheduled' daily run.
     *
     * @param  list<string>  $approvedDomains
     * @return array{queued: list<Scan>, skipped_paths: list<string>, total_pages: int, certificate_check_id: int|null}
     */
    public function dispatchScheduledTarget(Target $target, string $unifiedRunId, array $approvedDomains): array
    {
        $pages = $target->registeredPages();
        $paths = array_column($pages, 'path');
        $policy = new TargetEntryPolicy;
        foreach ($paths as $pagePath) {
            $policy->assertValidPath($pagePath);
        }

        $result = $this->dispatchBatchAtomic(
            $target,
            null,
            'scheduled',
            $paths,
            $unifiedRunId,
            null,
            $approvedDomains,
            singlePageMode: false,
        );

        return [
            'queued' => $result['queued'],
            'skipped_paths' => $result['skipped_paths'],
            'total_pages' => count($pages),
            'certificate_check_id' => $result['certificate_check_id'],
        ];
    }

    /**
     * Atomically create Scan + linked AvailabilityCheck(s) + at most ONE CertificateCheck,
     * and dispatch queue jobs ONLY after transaction commit so failures never leave orphan rows.
     *
     * @param  list<string>  $paths
     * @param  list<string>  $approvedDomains
     * @return array{queued: list<Scan>, skipped_paths: list<string>, certificate_check_id: int|null}
     */
    private function dispatchBatchAtomic(
        Target $target,
        ?User $actor,
        string $trigger,
        array $paths,
        string $unifiedRunId,
        ?PublicScanSession $activeSession,
        array $approvedDomains,
        bool $singlePageMode,
    ): array {
        $supportsUnifiedAvailability = Schema::hasTable('availability_checks')
            && Schema::hasColumn('availability_checks', 'scan_id');
        $supportsUnifiedCertificate = Schema::hasTable('certificate_checks')
            && Schema::hasColumn('certificate_checks', 'unified_run_id');

        try {
            return DB::transaction(function () use (
                $target,
                $actor,
                $trigger,
                $paths,
                $unifiedRunId,
                $activeSession,
                $approvedDomains,
                $singlePageMode,
                $supportsUnifiedAvailability,
                $supportsUnifiedCertificate,
            ): array {
                if (! Target::query()->whereKey($target->id)->where('is_active', true)->exists()) {
                    throw new DomainException('Target harus aktif sebelum scan publik dijadwalkan.');
                }

                $idlePaths = [];
                $skippedPaths = [];
                foreach ($paths as $pagePath) {
                    $alreadyActive = Scan::query()
                        ->where('target_id', $target->id)
                        ->where('target_path', $pagePath)
                        ->whereIn('status', ['queued', 'running'])
                        ->exists();

                    if ($alreadyActive) {
                        if ($singlePageMode) {
                            throw new DomainException('Halaman ini sudah memiliki scan yang sedang antre atau berjalan.');
                        }
                        $skippedPaths[] = $pagePath;
                    } else {
                        $idlePaths[] = $pagePath;
                    }
                }

                if ($idlePaths === []) {
                    throw new DomainException('Semua halaman terdaftar pada target ini sedang antre atau berjalan.');
                }

                $certCheck = null;
                $createdCertCheck = null;
                if ($supportsUnifiedCertificate) {
                    $existingCert = CertificateCheck::query()
                        ->where('target_id', $target->id)
                        ->whereIn('status', ['queued', 'running'])
                        ->latest('id')
                        ->first();

                    if ($existingCert instanceof CertificateCheck) {
                        $certCheck = $existingCert;
                    } else {
                        $certCheck = CertificateCheck::query()->create([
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
                        $createdCertCheck = $certCheck;
                    }
                }

                $queued = [];
                foreach ($idlePaths as $targetPath) {
                    $targetUrl = 'https://'.$target->host.$targetPath;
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

                    $queued[] = $scan;
                }

                if ($createdCertCheck instanceof CertificateCheck) {
                    $createdCertCheck->update(['scan_id' => $queued[0]->id]);
                }

                DB::afterCommit(function () use ($queued, $createdCertCheck, $supportsUnifiedAvailability): void {
                    foreach ($queued as $scan) {
                        try {
                            RunPublicScan::dispatch($scan->id)->onQueue('scans');
                        } catch (Throwable $exception) {
                            Scan::query()->whereKey($scan->id)->where('status', 'queued')->update([
                                'status' => 'failed',
                                'finished_at' => now()->utc(),
                                'failure_reason' => 'Scan publik gagal dimasukkan ke antrean.',
                            ]);
                            if ($supportsUnifiedAvailability) {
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
                    }

                    if ($createdCertCheck instanceof CertificateCheck) {
                        try {
                            RunCertificateCheck::dispatch($createdCertCheck->id)->onQueue('scans');
                        } catch (Throwable $exception) {
                            CertificateCheck::query()->whereKey($createdCertCheck->id)->where('status', 'queued')->update([
                                'status' => 'failed',
                                'classification' => 'inconclusive',
                                'finished_at' => now()->utc(),
                                'reason' => 'Pemeriksaan sertifikat TLS gagal dimasukkan ke antrean.',
                            ]);

                            throw $exception;
                        }
                    }
                });

                return [
                    'queued' => $queued,
                    'skipped_paths' => $skippedPaths,
                    'certificate_check_id' => $certCheck?->id,
                ];
            });
        } catch (UniqueConstraintViolationException $exception) {
            if ($singlePageMode && Scan::query()
                ->where('target_id', $target->id)
                ->where('target_path', $paths[0] ?? '/')
                ->whereIn('status', ['queued', 'running'])
                ->exists()) {
                throw new DomainException('Halaman ini sudah memiliki scan yang sedang antre atau berjalan.', previous: $exception);
            }

            throw $exception;
        }
    }
}
