<?php

declare(strict_types=1);

namespace App\Health;

use App\Models\CertificateCheck;

/**
 * Honest TLS certificate classifier (B04).
 *
 * Distinguishes proven validity, expiring soon within threshold, proven verification failure,
 * and inconclusive handshake/network errors without fabricating expiry.
 */
final class CertificateClassifier
{
    /**
     * @param  array{
     *     handshake_ok: bool,
     *     chain_valid: bool|null,
     *     hostname_matches: bool|null,
     *     days_remaining: int|null,
     *     failure_code: string|null
     * }  $raw
     * @return array{classification: string, reason: string}
     */
    public function classify(array $raw, int $thresholdDays = CertificateCheck::EXPIRING_SOON_THRESHOLD_DAYS): array
    {
        $threshold = max(1, $thresholdDays);

        if ($raw['handshake_ok'] === true && $raw['chain_valid'] === true && $raw['hostname_matches'] === true) {
            $days = $raw['days_remaining'];
            if (! is_int($days)) {
                return [
                    'classification' => 'inconclusive',
                    'reason' => 'Handshake TLS terverifikasi, tetapi tanggal masa berlaku sertifikat tidak tersedia pada metadata koneksi.',
                ];
            }

            if ($days < 0) {
                return [
                    'classification' => 'invalid',
                    'reason' => 'Masa berlaku sertifikat TLS telah berakhir.',
                ];
            }

            if ($days <= $threshold) {
                return [
                    'classification' => 'expiring_soon',
                    'reason' => "Sertifikat TLS valid, tetapi sisa masa berlaku {$days} hari (berada di dalam ambang peringatan {$threshold} hari).",
                ];
            }

            return [
                'classification' => 'valid',
                'reason' => "Sertifikat TLS valid, hostname cocok, dan rantai sertifikat terverifikasi (sisa {$days} hari).",
            ];
        }

        return match ($raw['failure_code'] ?? null) {
            'cert_expired' => [
                'classification' => 'invalid',
                'reason' => 'Verifikasi TLS membuktikan sertifikat telah kedaluwarsa.',
            ],
            'cert_not_yet_valid' => [
                'classification' => 'invalid',
                'reason' => 'Verifikasi TLS membuktikan sertifikat belum memasuki masa berlaku.',
            ],
            'hostname_mismatch' => [
                'classification' => 'invalid',
                'reason' => 'Verifikasi TLS membuktikan hostname tidak cocok dengan sertifikat (CN/SAN).',
            ],
            'untrusted_chain' => [
                'classification' => 'invalid',
                'reason' => 'Verifikasi TLS membuktikan rantai sertifikat/CA tidak tepercaya oleh trust store.',
            ],
            'dns_or_connect_error' => [
                'classification' => 'inconclusive',
                'reason' => 'Koneksi atau resolusi DNS dari titik pemeriksaan gagal sebelum validasi sertifikat selesai; status sertifikat tidak dapat disimpulkan.',
            ],
            'pin_mismatch' => [
                'classification' => 'inconclusive',
                'reason' => 'Alamat IP koneksi tidak cocok dengan hasil validasi DNS; pemeriksaan sertifikat dihentikan.',
            ],
            default => [
                'classification' => 'inconclusive',
                'reason' => 'Handshake TLS gagal tanpa bukti teknis spesifik mengenai cacat sertifikat; status sertifikat belum dapat disimpulkan.',
            ],
        };
    }
}
