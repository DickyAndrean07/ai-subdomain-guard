<?php

declare(strict_types=1);

namespace App\Scanning;

use App\Jobs\RunPublicScan;
use App\Models\Scan;
use App\Models\Target;
use App\Models\User;
use App\Network\TargetEntryPolicy;
use DomainException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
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

        return $this->dispatchValidatedPath($target, $actor, $trigger, $targetPath);
    }

    /**
     * Queue one separate scan job per registered page on this target, skipping pages already active.
     *
     * @return array{queued: list<Scan>, skipped_paths: list<string>, total_pages: int}
     */
    public function dispatchAllRegisteredPages(Target $target, ?User $actor, string $trigger = 'manual'): array
    {
        $this->dataset->assertMode('public');

        if ($trigger !== 'manual') {
            throw new DomainException('Pemicu scan publik hanya mendukung pemicu manual.');
        }

        $pages = $target->registeredPages();
        $queued = [];
        $skippedPaths = [];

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

            try {
                $queued[] = $this->dispatchValidatedPath($target, $actor, $trigger, $pagePath);
            } catch (DomainException $exception) {
                if ($exception->getMessage() === 'Halaman ini sudah memiliki scan yang sedang antre atau berjalan.') {
                    $skippedPaths[] = $pagePath;

                    continue;
                }

                throw $exception;
            }
        }

        if ($queued === []) {
            throw new DomainException('Semua halaman terdaftar pada target ini sedang antre atau berjalan.');
        }

        return [
            'queued' => $queued,
            'skipped_paths' => $skippedPaths,
            'total_pages' => count($pages),
        ];
    }

    private function dispatchValidatedPath(Target $target, ?User $actor, string $trigger, string $targetPath): Scan
    {
        $targetUrl = 'https://'.$target->host.$targetPath;
        $this->gate->assertReady($target->host, $targetPath);

        $activeSession = $this->gate->activeRiskAcceptedSession();
        $approvedDomains = $this->gate->approvedDomains();

        try {
            return DB::transaction(function () use ($target, $actor, $trigger, $activeSession, $approvedDomains, $targetPath, $targetUrl): Scan {
                if (! Target::query()->whereKey($target->id)->where('is_active', true)->exists()) {
                    throw new DomainException('Target harus aktif sebelum scan publik dijadwalkan.');
                }

                $scan = Scan::query()->create([
                    'target_id' => $target->id,
                    'target_path' => $targetPath,
                    'trigger' => $trigger,
                    'user_id' => $actor?->id,
                    'status' => 'queued',
                    'checker_version' => 'public-transport-1.0.0',
                    'configuration' => [
                        'mode' => 'public',
                        'target_path' => $targetPath,
                        'target_url' => $targetUrl,
                        'public_session_id' => $activeSession?->id,
                        'scope_domains' => $approvedDomains,
                        'redirects' => false,
                        'max_bytes' => 2097152,
                        'connect_timeout' => 5,
                        'timeout' => 15,
                    ],
                ]);

                DB::afterCommit(function () use ($scan): void {
                    try {
                        RunPublicScan::dispatch($scan->id)->onQueue('scans');
                    } catch (Throwable $exception) {
                        Scan::query()->whereKey($scan->id)->where('status', 'queued')->update([
                            'status' => 'failed',
                            'finished_at' => now()->utc(),
                            'failure_reason' => 'Scan publik gagal dimasukkan ke antrean.',
                        ]);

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
