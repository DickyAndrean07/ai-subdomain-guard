<?php

declare(strict_types=1);

namespace App\Health;

use App\Models\AvailabilityCheck;
use App\Models\CertificateCheck;
use App\Models\Scan;
use App\Models\Target;
use App\Network\DnsResolver;
use App\Network\HttpsEndpoint;
use App\Network\HttpsFetcher;
use App\Network\PublicIpPolicy;
use App\Network\TargetEntryPolicy;
use App\Network\TriggerAwareDnsResolver;
use App\Scanning\PublicNetworkConfigLoader;
use App\Scanning\PublicPilotGate;
use App\Scanning\Reservation\RequestMutex;
use App\Scanning\Reservation\ReservationGate;
use App\Support\TelegramNotifier;
use DomainException;
use Illuminate\Support\Facades\Schema;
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
            $this->gate->assertReadyForTrigger($check->trigger, $target->host, $targetPath);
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

        if ($this->hasRecentNetworkActivity($delaySeconds + 1, $check->id)) {
            Sleep::for($delaySeconds + 1)->seconds();

            if (! Target::query()->whereKey($target->id)->where('is_active', true)->exists()) {
                $check->update([
                    'status' => 'cancelled',
                    'classification' => 'inconclusive',
                    'finished_at' => now()->utc(),
                    'reason' => 'Target dinonaktifkan sebelum pemeriksaan ketersediaan dijalankan.',
                ]);

                return $check;
            }

            try {
                $this->gate->assertReadyForTrigger($check->trigger, $target->host, $targetPath);
            } catch (DomainException) {
                $check->update([
                    'status' => 'cancelled',
                    'classification' => 'inconclusive',
                    'finished_at' => now()->utc(),
                    'reason' => 'Sesi atau izin pemeriksaan publik berakhir saat menunggu cooldown.',
                ]);

                return $check;
            }
        }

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
                    $this->gate->assertReadyForTrigger($check->trigger, $target->host, $targetPath);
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

        $this->notifyTelegramIfActionable($target, $check);

        return $check;
    }

    /**
     * Complete a unified-scan AvailabilityCheck by reusing attempt #1 from the HTTP scan.
     *
     * Performs 0 extra HTTP requests when attempt #1 received ANY HTTP status (200..599).
     * Performs at most 1 bounded confirmation GET (attempt #2, staying within max_requests=2)
     * ONLY when attempt #1 failed with a DNS/connection/timeout error.
     *
     * @param  array{
     *     observed_at: string,
     *     duration_ms: int,
     *     pinned_ip: string|null,
     *     http_status: int|null,
     *     redirect_location: string|null,
     *     error_type: string|null
     * }  $firstAttempt
     */
    public function completeFromScan(AvailabilityCheck $check, Target $target, string $targetPath, array $firstAttempt): AvailabilityCheck
    {
        $claimed = AvailabilityCheck::query()
            ->whereKey($check->id)
            ->where('status', 'queued')
            ->update([
                'status' => 'running',
                'started_at' => now()->utc(),
            ]);

        if ($claimed !== 1) {
            return $check->fresh() ?? $check;
        }

        $recordedFirst = [
            'attempt' => 1,
            'source' => 'scan_http_reuse',
            'observed_at' => $firstAttempt['observed_at'],
            'duration_ms' => $firstAttempt['duration_ms'],
            'pinned_ip' => $firstAttempt['pinned_ip'],
            'http_status' => $firstAttempt['http_status'],
            'redirect_location' => $firstAttempt['redirect_location'],
            'error_type' => $firstAttempt['error_type'],
        ];

        $attempts = [[
            'http_status' => $firstAttempt['http_status'],
            'error_type' => $firstAttempt['error_type'],
            'redirect_location' => $firstAttempt['redirect_location'],
        ]];
        $attemptsLog = [$recordedFirst];

        $maxAttempts = max(1, min(AvailabilityCheck::MAX_ATTEMPTS, $check->max_attempts));

        // Only perform bounded confirmation #2 if attempt #1 had NO HTTP response due to a transport/network
        // error (never retry policy/SSRF/reservation denials recorded as request_denied_or_failed).
        if ($firstAttempt['http_status'] === null
            && $firstAttempt['error_type'] !== 'request_denied_or_failed'
            && $maxAttempts >= 2) {
            $approval = app(PublicNetworkConfigLoader::class)->resolve()['approval'];
            $delaySeconds = is_array($approval) && is_int($approval['delay_seconds'] ?? null)
                ? max(2, $approval['delay_seconds'])
                : 2;

            Sleep::for($delaySeconds)->seconds();

            $canRecheck = Target::query()->whereKey($target->id)->where('is_active', true)->exists();
            if ($canRecheck) {
                try {
                    $this->gate->assertReadyForTrigger($check->trigger, $target->host, $targetPath);
                } catch (DomainException) {
                    $canRecheck = false;
                }
            }

            if ($canRecheck) {
                $second = $this->probeOnce($check, $target, $targetPath, 2);
                $attempts[] = [
                    'http_status' => $second['http_status'],
                    'error_type' => $second['error_type'],
                    'redirect_location' => $second['redirect_location'],
                ];
                $attemptsLog[] = $second;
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
            'reused_from_scan' => true,
            'threshold_reached' => $classified['threshold_reached'],
            'in_app_notice' => $classified['in_app_notice'],
            'reason' => $classified['reason'],
            'attempts_log' => $attemptsLog,
            'finished_at' => now()->utc(),
        ]);

        $fresh = $check->fresh() ?? $check;
        $this->notifyTelegramIfActionable($target, $fresh);

        return $fresh;
    }

    private function notifyTelegramIfActionable(Target $target, AvailabilityCheck $check): void
    {
        try {
            app(TelegramNotifier::class)->notifyAvailabilityIssue($target, $check);
        } catch (Throwable) {
            // Fail-safe: kegagalan notifikasi Telegram tidak memengaruhi hasil cek akses.
        }
    }

    private function hasRecentNetworkActivity(int $windowSeconds, int $excludeAvailabilityId): bool
    {
        $cutoff = now()->utc()->subSeconds($windowSeconds);

        if (Scan::query()->where('finished_at', '>=', $cutoff)->exists()) {
            return true;
        }

        if (AvailabilityCheck::query()->whereKeyNot($excludeAvailabilityId)->where('finished_at', '>=', $cutoff)->exists()) {
            return true;
        }

        return Schema::hasTable('certificate_checks')
            && CertificateCheck::query()->where('finished_at', '>=', $cutoff)->exists();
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
                    $this->gate->assertReadyForTrigger($check->trigger, $host, $targetPath);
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
                        $resolvedIps = $this->dns instanceof TriggerAwareDnsResolver
                            ? $this->dns->resolveForTrigger($host, $check->trigger)
                            : $this->dns->resolve($host);
                        $ips = (new PublicIpPolicy)->validateAll($resolvedIps);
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
                    $this->gate->assertReadyForTrigger($check->trigger, $host, $targetPath);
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

                    $response = $this->fetcher->fetch(HttpsEndpoint::publicHost($host, $pinnedIp, $targetPath, $check->trigger), 'regular_user');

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
