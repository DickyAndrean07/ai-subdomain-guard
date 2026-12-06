<?php

declare(strict_types=1);

namespace App\Scanning;

use App\Health\AvailabilityCheckRunner;
use App\Models\AvailabilityCheck;
use App\Models\PublicScheduleRun;
use App\Models\Scan;
use App\Models\Target;
use App\Models\User;
use App\Network\ObservationWriter;
use App\Network\PublicTransport;
use App\Network\TargetEntryPolicy;
use DomainException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Sleep;
use Throwable;

/** Shared bounded public run, callable by CLI or queued UI trigger; no public scheduler is registered. */
final class PublicScanRunner
{
    public function __construct(
        private PublicPilotGate $gate,
        private PublicTransport $transport,
        private ObservationWriter $writer,
        private FindingSynchronizer $analyzer,
    ) {}

    public function run(Target $target, ?User $actor = null, string $trigger = 'manual'): Scan
    {
        $targetPath = (new TargetEntryPolicy)->assertValidPath($target->normalizedPath());
        $targetUrl = 'https://'.$target->host.$targetPath;

        $this->gate->assertReady($target->host, $targetPath);
        if (! in_array($trigger, ['manual', 'scheduled'], true)
            || ! $target->fresh()?->is_active) {
            throw new DomainException('Target atau pemicu tidak valid.');
        }
        $approval = app(PublicNetworkConfigLoader::class)->resolve()['approval'];
        $activeSession = $this->gate->activeRiskAcceptedSession();
        try {
            $scan = Scan::query()->create([
                'target_id' => $target->id, 'target_path' => $targetPath, 'user_id' => $actor?->id, 'trigger' => $trigger,
                'status' => 'running', 'started_at' => now()->utc(),
                'checker_version' => 'public-transport-1.0.0',
                'configuration' => [
                    'mode' => 'public',
                    'target_path' => $targetPath,
                    'target_url' => $targetUrl,
                    'public_session_id' => $activeSession?->id,
                    'approval' => $approval,
                    'redirects' => false,
                    'max_bytes' => 2097152,
                    'connect_timeout' => 5,
                    'timeout' => 15,
                ],
            ]);
        } catch (UniqueConstraintViolationException) {
            throw new DomainException('Target sudah memiliki scan aktif.');
        }

        return $this->executeScan($scan, $target, $targetPath, $approval);
    }

    public function runQueued(int $scanId): ?Scan
    {
        $claimed = Scan::query()
            ->whereKey($scanId)
            ->where('status', 'queued')
            ->update([
                'status' => 'running',
                'started_at' => now()->utc(),
            ]);

        if ($claimed !== 1) {
            return null;
        }

        $scan = Scan::query()->with('target')->find($scanId);
        if (! $scan instanceof Scan) {
            return null;
        }

        $target = $scan->target;
        if (! $target instanceof Target || ($scan->configuration['mode'] ?? null) !== 'public') {
            $scan->update([
                'status' => 'cancelled',
                'finished_at' => now()->utc(),
                'failure_reason' => 'Konteks scan publik tidak valid.',
            ]);
            $this->cancelLinkedAvailability($scan->id, 'Konteks scan publik tidak valid.');

            return $scan;
        }

        if (! $target->fresh()?->is_active) {
            $scan->update([
                'status' => 'cancelled',
                'finished_at' => now()->utc(),
                'failure_reason' => 'Target dinonaktifkan sebelum pemeriksaan publik dijalankan.',
            ]);
            $this->cancelLinkedAvailability($scan->id, 'Target dinonaktifkan sebelum pemeriksaan publik dijalankan.');
            $this->syncScheduleProgress($scan);

            return $scan;
        }

        $rawPath = $scan->configuration['target_path'] ?? '/';
        try {
            if (! is_string($rawPath)) {
                throw new DomainException('Snapshot path tidak valid.');
            }
            $targetPath = (new TargetEntryPolicy)->assertValidPath($rawPath);
            $this->gate->assertReadyForTrigger($scan->trigger, $target->host, $targetPath);
        } catch (DomainException) {
            $reason = $scan->trigger === 'scheduled'
                ? 'Izin jadwal otomatis tidak lagi aktif atau kedaluwarsa sebelum request.'
                : 'Sesi atau izin pemeriksaan publik tidak lagi aktif sebelum request.';
            $scan->update([
                'status' => 'cancelled',
                'finished_at' => now()->utc(),
                'failure_reason' => $reason,
            ]);
            $this->cancelLinkedAvailability($scan->id, $reason);
            $this->syncScheduleProgress($scan);

            return $scan;
        }

        $approval = app(PublicNetworkConfigLoader::class)->resolve()['approval'];
        $delaySeconds = is_array($approval) && is_int($approval['delay_seconds'] ?? null)
            ? max(2, $approval['delay_seconds'])
            : 2;

        // Respect global/host cooldown when back-to-back queued page scans run sequentially.
        if (Scan::query()
            ->whereKeyNot($scan->id)
            ->where('finished_at', '>=', now()->utc()->subSeconds($delaySeconds + 1))
            ->exists()) {
            Sleep::for($delaySeconds + 1)->seconds();

            if (! Target::query()->whereKey($target->id)->where('is_active', true)->exists()) {
                $scan->update([
                    'status' => 'cancelled',
                    'finished_at' => now()->utc(),
                    'failure_reason' => 'Target dinonaktifkan saat menunggu cooldown.',
                ]);
                $this->cancelLinkedAvailability($scan->id, 'Target dinonaktifkan saat menunggu cooldown.');
                $this->syncScheduleProgress($scan);

                return $scan;
            }

            try {
                $this->gate->assertReadyForTrigger($scan->trigger, $target->host, $targetPath);
            } catch (DomainException) {
                $reason = $scan->trigger === 'scheduled'
                    ? 'Izin jadwal otomatis berakhir saat menunggu cooldown.'
                    : 'Sesi atau izin pemeriksaan publik berakhir saat menunggu cooldown.';
                $scan->update([
                    'status' => 'cancelled',
                    'finished_at' => now()->utc(),
                    'failure_reason' => $reason,
                ]);
                $this->cancelLinkedAvailability($scan->id, $reason);
                $this->syncScheduleProgress($scan);

                return $scan;
            }
        }

        return $this->executeScan($scan, $target, $targetPath, $approval);
    }

    /**
     * @param  array<string, mixed>|null  $approval
     */
    private function executeScan(Scan $scan, Target $target, string $targetPath, ?array $approval): Scan
    {
        $failure = null;
        $targetUrl = 'https://'.$target->host.$targetPath;
        $firstAttempt = null;
        try {
            foreach (['regular_user', 'bot_simulated'] as $index => $identity) {
                $time = now()->utc();
                $start = hrtime(true);
                try {
                    $response = $this->transport->fetch($scan, $identity);
                } catch (Throwable) {
                    $response = ['status' => null, 'body' => '', 'truncated' => false,
                        'error' => 'request_denied_or_failed', 'user_agent' => null,
                        'location' => null, 'content_type' => null];
                }
                $durationMs = (int) round((hrtime(true) - $start) / 1_000_000);
                if ($index === 0) {
                    $pinnedIp = DB::table('public_request_attempts')
                        ->where('scan_id', $scan->id)
                        ->where('identity', 'regular_user')
                        ->value('pinned_ip');
                    $firstAttempt = [
                        'observed_at' => $time->toIso8601String(),
                        'duration_ms' => $durationMs,
                        'pinned_ip' => is_string($pinnedIp) ? $pinnedIp : null,
                        'http_status' => $response['status'],
                        'redirect_location' => $response['location'],
                        'error_type' => $response['error'],
                    ];
                }
                $this->writer->write($scan, $identity, $targetUrl, $response, $time, $start);
                if ($response['error'] !== null || $response['truncated'] || $response['location'] !== null || $response['status'] !== 200) {
                    break;
                }
                if ($index === 0) {
                    $delaySeconds = is_array($approval) && is_int($approval['delay_seconds'] ?? null)
                        ? max(2, $approval['delay_seconds'])
                        : 2;
                    Sleep::for($delaySeconds)->seconds();
                }
            }
            $this->analyzer->analyze($scan);
        } catch (Throwable) {
            $failure = 'Pemeriksaan publik berhenti; bukti parsial dipertahankan.';
        }
        $total = $scan->observations()->count();
        $successful = $scan->observations()->whereNull('error_type')->count();
        $scan->update([
            'status' => $failure === null && $total === 2 && $successful === 2 ? 'completed' : ($successful > 0 ? 'partial' : 'failed'),
            'finished_at' => now()->utc(),
            'failure_reason' => $failure ?? ($total < 2 ? 'Stop policy menghentikan sisa request.' : null),
        ]);

        if ($firstAttempt !== null && Schema::hasTable('availability_checks') && Schema::hasColumn('availability_checks', 'scan_id')) {
            $linkedAvailability = AvailabilityCheck::query()
                ->where('scan_id', $scan->id)
                ->where('status', 'queued')
                ->latest('id')
                ->first();

            if ($linkedAvailability instanceof AvailabilityCheck) {
                app(AvailabilityCheckRunner::class)->completeFromScan($linkedAvailability, $target, $targetPath, $firstAttempt);
            }
        }

        $this->syncScheduleProgress($scan);

        return $scan;
    }

    private function syncScheduleProgress(Scan $scan): void
    {
        if ($scan->trigger !== 'scheduled') {
            return;
        }

        $unifiedRunId = is_array($scan->configuration) && is_string($scan->configuration['unified_run_id'] ?? null)
            ? $scan->configuration['unified_run_id']
            : null;
        PublicScheduleRun::syncProgressForUnifiedRun($unifiedRunId);
    }

    private function cancelLinkedAvailability(int $scanId, string $reason): void
    {
        if (! Schema::hasTable('availability_checks') || ! Schema::hasColumn('availability_checks', 'scan_id')) {
            return;
        }

        AvailabilityCheck::query()
            ->where('scan_id', $scanId)
            ->whereIn('status', ['queued', 'running'])
            ->update([
                'status' => 'cancelled',
                'classification' => 'inconclusive',
                'finished_at' => now()->utc(),
                'reason' => $reason,
            ]);
    }
}
