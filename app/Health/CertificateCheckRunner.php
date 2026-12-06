<?php

declare(strict_types=1);

namespace App\Health;

use App\Models\CertificateCheck;
use App\Models\Target;
use App\Network\DnsResolver;
use App\Network\HttpsEndpoint;
use App\Network\PublicIpPolicy;
use App\Network\TlsCertificateInspector;
use App\Scanning\PublicPilotGate;
use App\Scanning\Reservation\RequestMutex;
use App\Scanning\Reservation\ReservationGate;
use Carbon\CarbonImmutable;
use DomainException;
use Throwable;

/**
 * Hostname-level TLS certificate probe runner (B04).
 *
 * Strictly verifies TLS through PinnedTlsCertificateInspector without insecure fallbacks.
 */
final class CertificateCheckRunner
{
    public function __construct(
        private readonly PublicPilotGate $gate,
        private readonly DnsResolver $dns,
        private readonly TlsCertificateInspector $inspector,
        private readonly RequestMutex $mutex,
        private readonly ReservationGate $reservations,
        private readonly CertificateClassifier $classifier,
    ) {}

    public function runQueued(int $checkId): ?CertificateCheck
    {
        $claimed = CertificateCheck::query()
            ->whereKey($checkId)
            ->where('status', 'queued')
            ->update([
                'status' => 'running',
                'started_at' => now()->utc(),
            ]);

        if ($claimed !== 1) {
            return null;
        }

        $check = CertificateCheck::query()->with('target')->find($checkId);
        if (! $check instanceof CertificateCheck) {
            return null;
        }

        $target = $check->target;
        if (! $target instanceof Target || ! $target->fresh()?->is_active) {
            $check->update([
                'status' => 'cancelled',
                'classification' => 'inconclusive',
                'finished_at' => now()->utc(),
                'reason' => 'Target dinonaktifkan sebelum pemeriksaan sertifikat TLS dijalankan.',
            ]);

            return $check;
        }

        $host = $target->host;
        try {
            $this->gate->assertReady($host, '/');
        } catch (DomainException) {
            $check->update([
                'status' => 'cancelled',
                'classification' => 'inconclusive',
                'finished_at' => now()->utc(),
                'reason' => 'Sesi atau izin pemeriksaan publik tidak lagi aktif sebelum pemeriksaan TLS.',
            ]);

            return $check;
        }

        $pinnedIp = null;
        $resolvedAddresses = [];
        $checkedAt = now()->utc();

        try {
            $raw = $this->mutex->run(function () use ($check, $target, $host, &$pinnedIp, &$resolvedAddresses, $checkedAt): array {
                $reservation = $this->reservations->reserve($host, $check->id);
                if ($reservation === null) {
                    return $this->failedRaw($checkedAt, 'dns_or_connect_error');
                }

                try {
                    $this->gate->assertReady($host, '/');
                    if (! Target::query()->whereKey($target->id)->where('host', $host)->where('is_active', true)->exists()) {
                        return $this->failedRaw($checkedAt, 'handshake_inconclusive');
                    }

                    try {
                        $resolvedAddresses = (new PublicIpPolicy)->validateAll($this->dns->resolve($host));
                    } catch (DomainException) {
                        return $this->failedRaw($checkedAt, 'dns_or_connect_error');
                    }

                    $pinnedIp = $resolvedAddresses[0];
                    $this->gate->assertReady($host, '/');
                    if ($this->reservations->authorizeForRequest($reservation) === null) {
                        return $this->failedRaw($checkedAt, 'handshake_inconclusive');
                    }

                    return $this->inspector->inspect(HttpsEndpoint::publicHost($host, $pinnedIp, '/'));
                } finally {
                    $this->reservations->release($reservation);
                }
            });
        } catch (Throwable) {
            $raw = $this->failedRaw($checkedAt, 'handshake_inconclusive');
        }

        $classified = $this->classifier->classify($raw, $check->warning_threshold_days);

        $check->update([
            'status' => 'completed',
            'classification' => $classified['classification'],
            'pinned_ip' => $pinnedIp,
            'resolved_addresses' => $resolvedAddresses !== [] ? $resolvedAddresses : null,
            'checked_at' => $raw['checked_at'],
            'valid_from' => $raw['valid_from'],
            'valid_to' => $raw['valid_to'],
            'days_remaining' => $raw['days_remaining'],
            'hostname_matches' => $raw['hostname_matches'],
            'chain_valid' => $raw['chain_valid'],
            'issuer_cn' => $raw['issuer_cn'],
            'subject_cn' => $raw['subject_cn'],
            'san_entries' => $raw['san_entries'] !== [] ? $raw['san_entries'] : null,
            'failure_code' => $raw['failure_code'],
            'reason' => $classified['reason'],
            'finished_at' => now()->utc(),
        ]);

        return $check;
    }

    /**
     * @return array{
     *     handshake_ok: bool,
     *     checked_at: CarbonImmutable,
     *     valid_from: null,
     *     valid_to: null,
     *     days_remaining: null,
     *     hostname_matches: null,
     *     chain_valid: null,
     *     issuer_cn: null,
     *     subject_cn: null,
     *     san_entries: list<string>,
     *     failure_code: string
     * }
     */
    private function failedRaw(CarbonImmutable $checkedAt, string $failureCode): array
    {
        return [
            'handshake_ok' => false,
            'checked_at' => $checkedAt,
            'valid_from' => null,
            'valid_to' => null,
            'days_remaining' => null,
            'hostname_matches' => null,
            'chain_valid' => null,
            'issuer_cn' => null,
            'subject_cn' => null,
            'san_entries' => [],
            'failure_code' => $failureCode,
        ];
    }
}
