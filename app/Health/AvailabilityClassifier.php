<?php

declare(strict_types=1);

namespace App\Health;

use App\Models\AvailabilityCheck;

/**
 * Honest single-vantage-point availability classifier (B03).
 *
 * Never declares a site down from a single timeout/DNS failure or from HTTP 403/429/5xx.
 */
final class AvailabilityClassifier
{
    /**
     * @param  list<array{http_status: int|null, error_type: string|null, redirect_location: string|null}>  $attempts
     * @return array{
     *     classification: string,
     *     http_status: int|null,
     *     redirect_location: string|null,
     *     error_type: string|null,
     *     recheck_performed: bool,
     *     threshold_reached: bool,
     *     in_app_notice: string|null,
     *     reason: string
     * }
     */
    public function classify(array $attempts, int $maxAttempts = AvailabilityCheck::MAX_ATTEMPTS): array
    {
        $count = count($attempts);
        $recheckPerformed = $count > 1;

        if ($count === 0) {
            return [
                'classification' => 'inconclusive',
                'http_status' => null,
                'redirect_location' => null,
                'error_type' => null,
                'recheck_performed' => false,
                'threshold_reached' => false,
                'in_app_notice' => null,
                'reason' => 'Belum ada percobaan permintaan yang terekam; status tidak dapat disimpulkan.',
            ];
        }

        $last = $attempts[$count - 1];
        $status = $last['http_status'];
        $errorType = $last['error_type'];
        $redirectLocation = $last['redirect_location'];

        if ($status !== null) {
            if ($status >= 200 && $status <= 399) {
                $reason = $status >= 300
                    ? "Server merespons dengan HTTP {$status} (redirect tidak diikuti secara otomatis)."
                    : "Server merespons normal dengan HTTP {$status}.";

                if ($recheckPerformed) {
                    $reason .= ' Merespons pada percobaan konfirmasi ke-2 setelah percobaan pertama gagal.';
                }

                return [
                    'classification' => 'responding',
                    'http_status' => $status,
                    'redirect_location' => $redirectLocation,
                    'error_type' => null,
                    'recheck_performed' => $recheckPerformed,
                    'threshold_reached' => false,
                    'in_app_notice' => null,
                    'reason' => $reason,
                ];
            }

            if (in_array($status, [403, 429], true)) {
                $reason = "Server merespons dengan HTTP {$status} (akses dibatasi / rate-limit). Pemeriksaan dihentikan sesuai stop policy; tidak disimpulkan sebagai situs down.";
            } elseif ($status >= 500 && $status <= 599) {
                $reason = "Server merespons dengan error HTTP {$status}. Server masih dapat dijangkau namun mengembalikan error, bukan otomatis situs down.";
            } else {
                $reason = "Server merespons dengan status error klien HTTP {$status}; halaman tetap merespons dari titik pemeriksaan.";
            }

            return [
                'classification' => 'responding_with_error',
                'http_status' => $status,
                'redirect_location' => $redirectLocation,
                'error_type' => $errorType,
                'recheck_performed' => $recheckPerformed,
                'threshold_reached' => false,
                'in_app_notice' => null,
                'reason' => $reason,
            ];
        }

        $consecutiveFailures = 0;
        foreach ($attempts as $attempt) {
            if ($attempt['http_status'] === null) {
                $consecutiveFailures++;
            }
        }

        $required = max(2, $maxAttempts);
        if ($consecutiveFailures >= $required) {
            $detail = $errorType !== null ? " ({$errorType})" : '';

            return [
                'classification' => 'unreachable_from_probe',
                'http_status' => null,
                'redirect_location' => null,
                'error_type' => $errorType,
                'recheck_performed' => true,
                'threshold_reached' => true,
                'in_app_notice' => "Ambang konfirmasi tercapai ({$consecutiveFailures}/{$required} percobaan gagal berturut-turut dari titik pemeriksaan lokal{$detail}). Lakukan verifikasi manual dari jaringan lain sebelum menyimpulkan layanan down secara global.",
                'reason' => "URL tidak dapat diakses dari titik pemeriksaan lokal pada {$consecutiveFailures}/{$required} percobaan berbatas{$detail}. Ini observasi dari satu titik pemeriksaan, bukan vonis global situs down.",
            ];
        }

        $detail = $errorType !== null ? " ({$errorType})" : '';

        return [
            'classification' => 'inconclusive',
            'http_status' => null,
            'redirect_location' => null,
            'error_type' => $errorType,
            'recheck_performed' => $recheckPerformed,
            'threshold_reached' => false,
            'in_app_notice' => null,
            'reason' => "Satu kegagalan koneksi/DNS/timeout{$detail} dari titik pemeriksaan lokal tanpa konfirmasi ulang yang tuntas; belum cukup untuk menyimpulkan tidak dapat diakses.",
        ];
    }
}
