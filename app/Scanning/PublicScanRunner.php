<?php

declare(strict_types=1);

namespace App\Scanning;

use App\Models\Scan;
use App\Models\Target;
use App\Models\User;
use App\Network\ObservationWriter;
use App\Network\PublicTransport;
use DomainException;
use Illuminate\Database\UniqueConstraintViolationException;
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
        $this->gate->assertReady($target->host);
        if (! in_array($trigger, ['manual', 'scheduled'], true)
            || ! $target->fresh()?->is_active) {
            throw new DomainException('Target atau pemicu tidak valid.');
        }
        $approval = app(PublicNetworkConfigLoader::class)->resolve()['approval'];
        $activeSession = $this->gate->activeRiskAcceptedSession();
        try {
            $scan = Scan::query()->create([
                'target_id' => $target->id, 'user_id' => $actor?->id, 'trigger' => $trigger,
                'status' => 'running', 'started_at' => now()->utc(),
                'checker_version' => 'public-transport-1.0.0',
                'configuration' => [
                    'mode' => 'public',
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

        return $this->executeScan($scan, $target, $approval);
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

            return $scan;
        }

        if (! $target->fresh()?->is_active) {
            $scan->update([
                'status' => 'cancelled',
                'finished_at' => now()->utc(),
                'failure_reason' => 'Target dinonaktifkan sebelum pemeriksaan publik dijalankan.',
            ]);

            return $scan;
        }

        try {
            $this->gate->assertReady($target->host);
        } catch (DomainException) {
            $scan->update([
                'status' => 'cancelled',
                'finished_at' => now()->utc(),
                'failure_reason' => 'Sesi atau izin pemeriksaan publik tidak lagi aktif sebelum request.',
            ]);

            return $scan;
        }

        $approval = app(PublicNetworkConfigLoader::class)->resolve()['approval'];

        return $this->executeScan($scan, $target, $approval);
    }

    /**
     * @param  array<string, mixed>|null  $approval
     */
    private function executeScan(Scan $scan, Target $target, ?array $approval): Scan
    {
        $failure = null;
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
                $this->writer->write($scan, $identity, 'https://'.$target->host.'/', $response, $time, $start);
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

        return $scan;
    }
}
