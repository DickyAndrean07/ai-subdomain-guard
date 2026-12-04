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

/** Shared bounded public run, callable by an authorized trigger; no public scheduler is registered. */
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
        try {
            $scan = Scan::query()->create([
                'target_id' => $target->id, 'user_id' => $actor?->id, 'trigger' => $trigger,
                'status' => 'running', 'started_at' => now()->utc(),
                'checker_version' => 'public-transport-1.0.0',
                'configuration' => ['mode' => 'public', 'approval' => $approval,
                    'redirects' => false, 'max_bytes' => 2097152, 'connect_timeout' => 5, 'timeout' => 15],
            ]);
        } catch (UniqueConstraintViolationException) {
            throw new DomainException('Target sudah memiliki scan aktif.');
        }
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
