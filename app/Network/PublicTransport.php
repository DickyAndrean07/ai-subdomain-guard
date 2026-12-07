<?php

declare(strict_types=1);

namespace App\Network;

use App\Models\Scan;
use App\Models\Target;
use App\Scanning\PublicPilotGate;
use App\Scanning\Reservation\RequestMutex;
use App\Scanning\Reservation\ReservationGate;
use DomainException;
use Illuminate\Support\Facades\DB;

/** One request, behind the same local mutex and SQLite gate for every trigger. */
final class PublicTransport
{
    public function __construct(
        private PublicPilotGate $pilot,
        private DnsResolver $dns,
        private HttpsFetcher $transport,
        private RequestMutex $mutex,
        private ReservationGate $reservations,
    ) {}

    /** @return array{status: int|null, body: string, truncated: bool, error: string|null, user_agent: string, location: string|null, content_type: string|null} */
    public function fetch(Scan $scan, string $identity): array
    {
        $host = $scan->target->host;
        $rawPath = $scan->configuration['target_path'] ?? '/';
        if (! is_string($rawPath)) {
            throw new DomainException('Snapshot path scan publik tidak valid.');
        }
        $path = (new TargetEntryPolicy)->assertValidPath($rawPath);
        $this->pilot->assertReadyForTrigger($scan->trigger, $host, $path);
        if (($scan->configuration['mode'] ?? null) !== 'public' || $scan->status !== 'running'
            || ! in_array($identity, ['regular_user', 'bot_simulated'], true)
            || $scan->observations()->count() >= 2
            || $scan->observations()->where('identity', $identity)->exists()) {
            throw new DomainException('Konteks scan publik tidak valid.');
        }

        return $this->mutex->run(function () use ($scan, $host, $path, $identity): array {
            $reservation = $this->reservations->reserve($host, $scan->id);
            if ($reservation === null) {
                throw new DomainException('Reservasi request ditolak.');
            }
            try {
                $this->pilot->assertReadyForTrigger($scan->trigger, $host, $path);
                $this->assertActive($scan, $host);
                $attempts = DB::table('public_request_attempts')->where('scan_id', $scan->id)->get();
                if ($attempts->contains('identity', $identity)
                    || ($identity === 'regular_user' && $attempts->isNotEmpty())
                    || ($identity === 'bot_simulated' && ($attempts->count() !== 1
                        || $attempts->first()->state !== 'continue'))) {
                    throw new DomainException('Batas request atau stop policy tercapai.');
                }
                // An interrupted request stays terminal; no automatic retry after crash.
                DB::table('public_request_attempts')->insert([
                    'scan_id' => $scan->id, 'identity' => $identity, 'state' => 'stop', 'created_at' => now()->utc(),
                ]);
                // Fresh resolution for EACH request, under the I/O lock; no cached target IP.
                $resolvedIps = $this->dns instanceof TriggerAwareDnsResolver
                    ? $this->dns->resolveForTrigger($host, $scan->trigger)
                    : $this->dns->resolve($host);
                $ips = (new PublicIpPolicy)->validateAll($resolvedIps);
                $this->pilot->assertReadyForTrigger($scan->trigger, $host, $path);
                $this->assertActive($scan, $host);
                if ($this->reservations->authorizeForRequest($reservation) === null) {
                    throw new DomainException('Target/scan/reservasi berubah sebelum koneksi.');
                }
                DB::table('public_request_attempts')->where('scan_id', $scan->id)->where('identity', $identity)->update([
                    'pinned_ip' => $ips[0], 'resolved_addresses' => json_encode($ips, JSON_THROW_ON_ERROR), 'validated_at' => now()->utc(),
                ]);

                $response = $this->transport->fetch(HttpsEndpoint::publicHost($host, $ips[0], $path, $scan->trigger), $identity);
                if ($response['status'] === 200 && $response['error'] === null
                    && ! $response['truncated'] && $response['location'] === null) {
                    DB::table('public_request_attempts')->where('scan_id', $scan->id)
                        ->where('identity', $identity)->update(['state' => 'continue']);
                }

                return $response;
            } finally {
                if (! $this->reservations->release($reservation)) {
                    throw new DomainException('Pelepasan reservasi gagal.');
                }
            }
        });
    }

    private function assertActive(Scan $scan, string $host): void
    {
        $current = Scan::query()->findOrFail($scan->id);
        if ($current->status !== 'running' || ($current->configuration['mode'] ?? null) !== 'public'
            || $current->target_id !== $scan->target_id
            || ! Target::query()->whereKey($scan->target_id)->where('host', $host)->where('is_active', true)->exists()) {
            throw new DomainException('Target/scan tidak aktif atau berubah.');
        }
    }
}
