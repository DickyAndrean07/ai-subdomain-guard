<?php

declare(strict_types=1);

namespace App\Health;

use App\Models\AvailabilityCheck;
use App\Models\Target;
use App\Network\DnsResolver;
use App\Network\HttpsEndpoint;
use App\Network\HttpsFetcher;
use App\Network\PublicIpPolicy;
use App\Network\TargetEntryPolicy;
use App\Scanning\PublicNetworkConfigLoader;
use App\Scanning\PublicPilotGate;
use App\Scanning\Reservation\RequestMutex;
use App\Scanning\Reservation\ReservationGate;
use DomainException;
use Illuminate\Support\Sleep;
use Throwable;

/**
 * Bounded public availability probe runner (B03).
 *
 * Uses existing gate, mutex, reservation, DNS/IP pinning, and strict TLS transport.
 * Performs at most 1 bounded confirmation recheck (2 attempts total) ONLY when attempt #1
 * fails with a DNS/connection/timeout error (never on HTTP 200..599 including 403/429/5xx).
 */
final class AvailabilityCheckRunner
{
    public function __construct(
        private readonly PublicPilotGate $gate,
        private readonly DnsResolver $dns,
        private readonly HttpsFetcher $fetcher,
        private readonly RequestMutex $mutex,
        private readonly ReservationGate $reservations,
        private readonly AvailabilityClassifier $classifier,
    ) {}

    public function runQueued(int $checkId): ?AvailabilityCheck
    {
        $claimed = AvailabilityCheck::query()
            ->whereKey($checkId)
            ->where('status', 'queued')
            ->update([
                'status' => 'running',
                'started_at' => now()->utc(),
            ]);

        if ($claimed !== 1) {
            return null;
        }

        $check = AvailabilityCheck::query()->with('target')->find($checkId);
        if (! $check instanceof AvailabilityCheck) {
            return null;
        }

        $target = $check->target;
        if (! $target instanceof Target || ! $target->fresh()?->is_active) {
            $check->update([
                'status' => 'cancelled',
                'classification' => 'inconclusive',
                'finished_at' => now()->utc(),
                'reason' => 'Target dinonaktifkan sebelum pemeriksaan ketersediaan dijalankan.',
            ]);

            return $check;
        }

        try {
            $targetPath = (new TargetEntryPolicy)->assertValidPath($check->target_path);
            $this->gate->assertReady($target->host, $targetPath);
        } catch (DomainException) {
            $check->update([
                'status' => 'cancelled',
                'classification' => 'inconclusive',
                'finished_at' => now()->utc(),
                'reason' => 'Sesi atau izin pemeriksaan publik tidak lagi aktif sebelum request.',
            ]);

            return $check;
        }

        $approval = app(PublicNetworkConfigLoader::class)->resolve()['approval'];
        $delaySeconds = is_array($approval) && is_int($approval['delay_seconds'] ?? null)
            ? max(2, $approval['delay_seconds'])
            : 2;

        $attempts = [];
        $attemptsLog = [];
        $maxAttempts = max(1, min(AvailabilityCheck::MAX_ATTEMPTS, $check->max_attempts));

        for ($attemptNumber = 1; $attemptNumber <= $maxAttempts; $attemptNumber++) {
            if ($attemptNumber > 1) {
                Sleep::for($delaySeconds)->seconds();

                if (! Target::query()->whereKey($target->id)->where('is_active', true)->exists()) {
                    break;
                }

                try {
                    $this->gate->assertReady($target->host, $targetPath);
                } catch (DomainException) {
                    break;
                }
            }

            $recorded = $this->probeOnce($check, $target, $targetPath, $attemptNumber);
            $attempts[] = [
                'http_status' => $recorded['http_status'],
                'error_type' => $recorded['error_type'],
                'redirect_location' => $recorded['redirect_location'],
            ];
            $attemptsLog[] = $recorded;

            // Any HTTP response (200..599, including 403/429/5xx) stops immediately:
            // no confirmation retry on HTTP responses.
            if ($recorded['http_status'] !== null) {
                break;
            }
        }

        $classified = $this->classifier->classify($attempts, $maxAttempts);

        $check->update([
            'status' => 'completed',
            'classification' => $classified['classification'],
            'http_status' => $classified['http_status'],
            'redirect_location' => $classified['redirect_location'],
            'error_type' => $classified['error_type'],
            'attempt_count' => count($attempts),
            'recheck_performed' => $classified['recheck_performed'],
            'threshold_reached' => $classified['threshold_reached'],
            'in_app_notice' => $classified['in_app_notice'],
            'reason' => $classified['reason'],
            'attempts_log' => $attemptsLog,
            'finished_at' => now()->utc(),
        ]);

        return $check;
    }

    /**
     * @return array{
     *     attempt: int,
     *     observed_at: string,
     *     duration_ms: int,
     *     pinned_ip: string|null,
     *     http_status: int|null,
     *     redirect_location: string|null,
     *     error_type: string|null
     * }
     */
    private function probeOnce(AvailabilityCheck $check, Target $target, string $targetPath, int $attemptNumber): array
    {
        $host = $target->host;
        $observedAt = now()->utc()->toIso8601String();
        $startedNs = hrtime(true);
        $pinnedIp = null;

        try {
            return $this->mutex->run(function () use ($check, $target, $host, $targetPath, $attemptNumber, $observedAt, $startedNs, &$pinnedIp): array {
                $reservation = $this->reservations->reserve($host, $check->id);
                if ($reservation === null) {
                    return [
                        'attempt' => $attemptNumber,
                        'observed_at' => $observedAt,
                        'duration_ms' => (int) round((hrtime(true) - $startedNs) / 1_000_000),
                        'pinned_ip' => null,
                        'http_status' => null,
                        'redirect_location' => null,
                        'error_type' => 'reservation_denied',
                    ];
                }

                try {
                    $this->gate->assertReady($host, $targetPath);
                    if (! Target::query()->whereKey($target->id)->where('host', $host)->where('is_active', true)->exists()) {
                        return [
                            'attempt' => $attemptNumber,
                            'observed_at' => $observedAt,
                            'duration_ms' => (int) round((hrtime(true) - $startedNs) / 1_000_000),
                            'pinned_ip' => null,
                            'http_status' => null,
                            'redirect_location' => null,
                            'error_type' => 'target_inactive',
                        ];
                    }

                    try {
                        $ips = (new PublicIpPolicy)->validateAll($this->dns->resolve($host));
                    } catch (DomainException) {
                        return [
                            'attempt' => $attemptNumber,
                            'observed_at' => $observedAt,
                            'duration_ms' => (int) round((hrtime(true) - $startedNs) / 1_000_000),
                            'pinned_ip' => null,
                            'http_status' => null,
                            'redirect_location' => null,
                            'error_type' => 'dns_or_ip_error',
                        ];
                    }

                    $pinnedIp = $ips[0];
                    $this->gate->assertReady($host, $targetPath);
                    if ($this->reservations->authorizeForRequest($reservation) === null) {
                        return [
                            'attempt' => $attemptNumber,
                            'observed_at' => $observedAt,
                            'duration_ms' => (int) round((hrtime(true) - $startedNs) / 1_000_000),
                            'pinned_ip' => $pinnedIp,
                            'http_status' => null,
                            'redirect_location' => null,
                            'error_type' => 'reservation_lost',
                        ];
                    }

                    $response = $this->fetcher->fetch(HttpsEndpoint::publicHost($host, $pinnedIp, $targetPath), 'regular_user');

                    return [
                        'attempt' => $attemptNumber,
                        'observed_at' => $observedAt,
                        'duration_ms' => (int) round((hrtime(true) - $startedNs) / 1_000_000),
                        'pinned_ip' => $pinnedIp,
                        'http_status' => $response['status'],
                        'redirect_location' => $response['location'],
                        'error_type' => $response['error'],
                    ];
                } finally {
                    $this->reservations->release($reservation);
                }
            });
        } catch (Throwable) {
            return [
                'attempt' => $attemptNumber,
                'observed_at' => $observedAt,
                'duration_ms' => (int) round((hrtime(true) - $startedNs) / 1_000_000),
                'pinned_ip' => $pinnedIp,
                'http_status' => null,
                'redirect_location' => null,
                'error_type' => 'request_denied_or_failed',
            ];
        }
    }
}
