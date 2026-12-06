<?php

declare(strict_types=1);

namespace App\Network;

use App\Scanning\PublicNetworkConfigLoader;
use App\Scanning\PublicPilotGate;
use Carbon\CarbonImmutable;
use DomainException;
use RuntimeException;
use Throwable;

/**
 * Strictly verified pinned TLS certificate inspector (B04).
 *
 * ALWAYS enforces CURLOPT_SSL_VERIFYPEER=true and CURLOPT_SSL_VERIFYHOST=2 with pinned IP via CURLOPT_RESOLVE.
 * Never disables TLS verification and never performs an insecure fallback connection.
 */
final class PinnedTlsCertificateInspector implements TlsCertificateInspector
{
    public function __construct(
        private int $connectTimeout = 5,
        private int $timeout = 10,
    ) {
        if ($connectTimeout < 1 || $connectTimeout > 5 || $timeout < $connectTimeout || $timeout > 15) {
            throw new DomainException('Batas timeout pemeriksaan TLS tidak valid.');
        }
    }

    public function inspect(HttpsEndpoint $endpoint): array
    {
        if (! $endpoint->fixture) {
            $resolved = app(PublicNetworkConfigLoader::class)->resolve();
            $pilotGate = app(PublicPilotGate::class);
            $transportAllowed = $resolved['transport_verified'] === true
                || $pilotGate->hasActiveRiskAcceptedSession()
                || $pilotGate->hasActiveScheduledAuthorization();
            if (app()->environment('testing') || getenv('GUARD_TEST_NETWORK') === '1'
                || $resolved['enabled'] !== true || ! $transportAllowed) {
                throw new DomainException('Pemeriksaan TLS publik dinonaktifkan.');
            }
            $pilotGate->assertTransportAllowed($endpoint->host, '/');
        }

        if ($endpoint->fixture && ! app()->environment('testing')) {
            throw new DomainException('Fixture TLS hanya untuk mode testing.');
        }

        $checkedAt = now()->utc()->toImmutable();
        $ip = str_contains($endpoint->ip, ':') ? '['.$endpoint->ip.']' : $endpoint->ip;
        $rootUrl = 'https://'.$endpoint->host.($endpoint->port === 443 ? '' : ':'.$endpoint->port).'/';

        $curl = curl_init();
        if ($curl === false) {
            throw new RuntimeException('Transport TLS tidak tersedia.');
        }

        $options = [
            CURLOPT_URL => $rootUrl,
            CURLOPT_RESOLVE => [$endpoint->host.':'.$endpoint->port.':'.$ip],
            CURLOPT_PROXY => '',
            CURLOPT_NOPROXY => '*',
            CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
            CURLOPT_REDIR_PROTOCOLS => CURLPROTO_HTTPS,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_MAXREDIRS => 0,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_CERTINFO => true,
            CURLOPT_NOBODY => true,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => $this->connectTimeout,
            CURLOPT_TIMEOUT => $this->timeout,
            CURLOPT_HTTP_VERSION => CURL_HTTP_VERSION_1_1,
            CURLOPT_FRESH_CONNECT => true,
            CURLOPT_FORBID_REUSE => true,
            CURLOPT_USERAGENT => 'AI-Subdomain-Guard/1.0 (TLS certificate check)',
            CURLOPT_HTTPHEADER => ['Connection: close'],
        ] + ($endpoint->caFile !== null && $endpoint->caFile !== '' ? [CURLOPT_CAINFO => $endpoint->caFile] : []);

        if (! curl_setopt_array($curl, $options)) {
            throw new RuntimeException('Opsi pemeriksaan TLS ditolak.');
        }

        $success = curl_exec($curl);
        $errno = curl_errno($curl);
        $curlError = curl_error($curl);
        $verifyResult = (int) curl_getinfo($curl, CURLINFO_SSL_VERIFYRESULT);
        $primaryIp = (string) curl_getinfo($curl, CURLINFO_PRIMARY_IP);
        $certInfo = curl_getinfo($curl, CURLINFO_CERTINFO);

        if ($primaryIp !== '' && inet_pton($primaryIp) !== inet_pton($endpoint->ip)) {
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
                'failure_code' => 'pin_mismatch',
            ];
        }

        if ($success !== false && $errno === 0 && $verifyResult === 0) {
            return $this->parseVerifiedCertInfo($checkedAt, $certInfo);
        }

        return $this->classifyVerificationFailure($checkedAt, $errno, $verifyResult, $curlError);
    }

    /**
     * @param  array<mixed>  $certInfo
     * @return array{
     *     handshake_ok: bool,
     *     checked_at: CarbonImmutable,
     *     valid_from: CarbonImmutable|null,
     *     valid_to: CarbonImmutable|null,
     *     days_remaining: int|null,
     *     hostname_matches: bool|null,
     *     chain_valid: bool|null,
     *     issuer_cn: string|null,
     *     subject_cn: string|null,
     *     san_entries: list<string>,
     *     failure_code: string|null
     * }
     */
    private function parseVerifiedCertInfo(CarbonImmutable $checkedAt, array $certInfo): array
    {
        $leaf = is_array($certInfo[0] ?? null) ? $certInfo[0] : [];

        $validFrom = $this->parseCertDate($leaf['Start date'] ?? null);
        $validTo = $this->parseCertDate($leaf['Expire date'] ?? null);
        $daysRemaining = null;
        if ($validTo !== null) {
            $diffSeconds = $validTo->getTimestamp() - $checkedAt->getTimestamp();
            $daysRemaining = (int) floor($diffSeconds / 86400);
        }

        $subjectCn = $this->extractCommonName($leaf['Subject'] ?? null);
        $issuerCn = $this->extractCommonName($leaf['Issuer'] ?? null);
        $sanEntries = $this->extractSanEntries($leaf['X509v3 Subject Alternative Name'] ?? null);

        return [
            'handshake_ok' => true,
            'checked_at' => $checkedAt,
            'valid_from' => $validFrom,
            'valid_to' => $validTo,
            'days_remaining' => $daysRemaining,
            'hostname_matches' => true,
            'chain_valid' => true,
            'issuer_cn' => $issuerCn,
            'subject_cn' => $subjectCn,
            'san_entries' => $sanEntries,
            'failure_code' => null,
        ];
    }

    /**
     * @return array{
     *     handshake_ok: bool,
     *     checked_at: CarbonImmutable,
     *     valid_from: CarbonImmutable|null,
     *     valid_to: CarbonImmutable|null,
     *     days_remaining: int|null,
     *     hostname_matches: bool|null,
     *     chain_valid: bool|null,
     *     issuer_cn: string|null,
     *     subject_cn: string|null,
     *     san_entries: list<string>,
     *     failure_code: string|null
     * }
     */
    private function classifyVerificationFailure(CarbonImmutable $checkedAt, int $errno, int $verifyResult, string $curlError): array
    {
        $lowerError = strtolower($curlError);

        // Proven OpenSSL X509 verification error codes
        $failureCode = 'handshake_inconclusive';
        $hostnameMatches = null;
        $chainValid = null;

        if ($verifyResult === 10 || str_contains($lowerError, 'certificate has expired')) {
            $failureCode = 'cert_expired';
            $chainValid = false;
        } elseif ($verifyResult === 9 || str_contains($lowerError, 'certificate is not yet valid')) {
            $failureCode = 'cert_not_yet_valid';
            $chainValid = false;
        } elseif ($verifyResult === 62
            || str_contains($lowerError, 'no alternative certificate subject name')
            || str_contains($lowerError, 'does not match target host')
            || str_contains($lowerError, 'subject name')
            || str_contains($lowerError, 'hostname mismatch')) {
            $failureCode = 'hostname_mismatch';
            $hostnameMatches = false;
        } elseif (in_array($verifyResult, [7, 18, 19, 20, 21, 24, 26, 27, 28], true)
            || str_contains($lowerError, 'certificate signature failure')
            || str_contains($lowerError, 'self-signed')
            || str_contains($lowerError, 'self signed')
            || str_contains($lowerError, 'unable to get local issuer')
            || str_contains($lowerError, 'unable to verify the first certificate')) {
            $failureCode = 'untrusted_chain';
            $chainValid = false;
        } elseif (in_array($errno, [
            CURLE_OPERATION_TIMEDOUT,
            CURLE_COULDNT_CONNECT,
            CURLE_COULDNT_RESOLVE_HOST,
            CURLE_GOT_NOTHING,
            CURLE_RECV_ERROR,
        ], true)) {
            $failureCode = 'dns_or_connect_error';
        }

        return [
            'handshake_ok' => false,
            'checked_at' => $checkedAt,
            'valid_from' => null,
            'valid_to' => null,
            'days_remaining' => null,
            'hostname_matches' => $hostnameMatches,
            'chain_valid' => $chainValid,
            'issuer_cn' => null,
            'subject_cn' => null,
            'san_entries' => [],
            'failure_code' => $failureCode,
        ];
    }

    private function parseCertDate(mixed $value): ?CarbonImmutable
    {
        if (! is_string($value) || trim($value) === '') {
            return null;
        }

        try {
            return CarbonImmutable::parse(trim($value))->utc();
        } catch (Throwable) {
            return null;
        }
    }

    private function extractCommonName(mixed $dn): ?string
    {
        if (! is_string($dn) || trim($dn) === '') {
            return null;
        }

        if (preg_match('/(?:^|,\s*)CN\s*=\s*([^,]+)/', $dn, $matches) === 1) {
            return $this->sanitizeLabel($matches[1]);
        }

        return $this->sanitizeLabel($dn);
    }

    /** @return list<string> */
    private function extractSanEntries(mixed $raw): array
    {
        if (! is_string($raw) || trim($raw) === '') {
            return [];
        }

        $entries = [];
        foreach (explode(',', $raw) as $part) {
            $cleaned = $this->sanitizeLabel(preg_replace('/^\s*DNS:\s*/i', '', $part) ?? '');
            if ($cleaned !== null) {
                $entries[] = $cleaned;
            }
            if (count($entries) >= 20) {
                break;
            }
        }

        return array_values(array_unique($entries));
    }

    private function sanitizeLabel(string $value): ?string
    {
        $clean = preg_replace('/[\x00-\x1F\x7F]+/', ' ', $value);
        $clean = trim((string) $clean);

        return $clean === '' ? null : mb_substr($clean, 0, 255, 'UTF-8');
    }
}
