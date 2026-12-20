<?php

declare(strict_types=1);

namespace App\Network;

use App\Scanning\PublicPilotGate;
use DomainException;
use RuntimeException;

final class PinnedHttpsTransport implements HttpsFetcher
{
    public const USER_AGENTS = [
        'standard_browser' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Safari/537.36',
        'regular_user' => 'Subdomain-Guard/2.0 (regular visitor)',
        'bot_simulated' => 'Subdomain-Guard/2.0 (Googlebot simulation; not Googlebot)',
    ];

    /** @var list<string> */
    private const ALLOWED_HEADER_TELEMETRY = [
        'content-type',
        'server',
        'cache-control',
        'x-powered-by',
        'cf-ray',
        'via',
        'x-cache',
        'location',
    ];

    public function __construct(private int $maxBytes = 2097152, private int $connectTimeout = 5, private int $timeout = 15)
    {
        if ($maxBytes < 1 || $maxBytes > 2097152 || $connectTimeout < 1 || $connectTimeout > 5
            || $timeout < $connectTimeout || $timeout > 15) {
            throw new DomainException('Batas transport tidak valid.');
        }
    }

    /** @return array<int, mixed> */
    public function options(HttpsEndpoint $endpoint, string $identity): array
    {
        if (! isset(self::USER_AGENTS[$identity])) {
            throw new DomainException('Identitas tidak valid.');
        }
        $ip = str_contains($endpoint->ip, ':') ? '['.$endpoint->ip.']' : $endpoint->ip;

        return [
            CURLOPT_URL => $endpoint->url(),
            CURLOPT_RESOLVE => [$endpoint->host.':'.$endpoint->port.':'.$ip],
            CURLOPT_PROXY => '',
            CURLOPT_NOPROXY => '*',
            CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
            CURLOPT_REDIR_PROTOCOLS => CURLPROTO_HTTPS,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_MAXREDIRS => 0,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_CONNECTTIMEOUT => $this->connectTimeout,
            CURLOPT_TIMEOUT => $this->timeout,
            CURLOPT_HTTPGET => true,
            CURLOPT_HTTP_VERSION => CURL_HTTP_VERSION_1_1,
            CURLOPT_FRESH_CONNECT => true,
            CURLOPT_FORBID_REUSE => true,
            CURLOPT_USERAGENT => self::USER_AGENTS[$identity],
            CURLOPT_HTTPHEADER => ['Accept: text/html', 'Accept-Encoding: identity', 'Cache-Control: no-cache', 'Pragma: no-cache', 'Connection: close'],
            // Fresh handle: no cookie engine, auth, operator headers or redirect state.
        ] + ($endpoint->caFile !== null ? [CURLOPT_CAINFO => $endpoint->caFile] : []);
    }

    /**
     * Strictly verify the trigger-bound gate right before opening a socket (no cross-gate fallback).
     */
    public function assertEndpointAuthorized(HttpsEndpoint $endpoint): void
    {
        if ($endpoint->fixture) {
            if (! app()->environment('testing')) {
                throw new DomainException('TLS fixture hanya untuk testing.');
            }

            return;
        }

        app(PublicPilotGate::class)->assertTransportAuthorizedForTrigger(
            $endpoint->trigger,
            $endpoint->host,
            $endpoint->path,
        );
    }

    public function fetch(HttpsEndpoint $endpoint, string $identity): array
    {
        if (! $endpoint->fixture && (app()->environment('testing') || getenv('GUARD_TEST_NETWORK') === '1')) {
            throw new DomainException('Transport publik dinonaktifkan.');
        }
        $this->assertEndpointAuthorized($endpoint);
        $options = $this->options($endpoint, $identity);
        $curl = curl_init();
        if ($curl === false) {
            throw new RuntimeException('Transport tidak tersedia.');
        }
        $body = '';
        $truncated = false;
        $headerBytes = 0;
        $headersTooLarge = false;
        $location = null;
        $contentType = null;
        $rawContentType = null;
        $contentTypeCount = 0;
        /** @var array<string, string> $responseHeaders */
        $responseHeaders = [];
        $allowedTelemetry = self::ALLOWED_HEADER_TELEMETRY;
        $maxHeaderBytes = 65536;

        $options[CURLOPT_HEADERFUNCTION] = static function ($handle, string $header) use (
            &$headerBytes,
            &$headersTooLarge,
            &$location,
            &$contentType,
            &$rawContentType,
            &$contentTypeCount,
            &$responseHeaders,
            $allowedTelemetry,
            $maxHeaderBytes,
        ): int {
            $headerBytes += strlen($header);
            if ($headerBytes > $maxHeaderBytes) {
                $headersTooLarge = true;

                return 0;
            }
            if (strncasecmp($header, 'HTTP/', 5) === 0) {
                $location = null;
                $contentType = null;
                $rawContentType = null;
                $contentTypeCount = 0;
                $responseHeaders = [];
            } elseif (str_contains($header, ':')) {
                [$name, $rawValue] = explode(':', $header, 2);
                $lower = strtolower(trim($name));
                $cleanValue = trim((string) preg_replace('/[\r\n\p{C}]+/u', ' ', $rawValue));

                if ($lower === 'location') {
                    $location = RedirectLocation::sanitize($rawValue);
                    if ($location !== '') {
                        $responseHeaders['location'] = mb_substr($location, 0, 191, 'UTF-8');
                    }
                } elseif ($lower === 'content-type') {
                    $contentTypeCount++;
                    $rawContentType = $contentTypeCount === 1
                        ? mb_substr($cleanValue, 0, 191, 'UTF-8')
                        : 'duplicate_content_type';
                    $contentType = $contentTypeCount === 1
                        && preg_match('/\A[ \t]*text\/html(?:[ \t]*;[ \t]*charset[ \t]*=[ \t]*(?:utf-8|"utf-8"))?[ \t]*\r?\n\z/iD', $rawValue)
                        ? 'text/html; charset=utf-8' : null;
                    $responseHeaders['content-type'] = $rawContentType;
                } elseif (in_array($lower, $allowedTelemetry, true) && $cleanValue !== '') {
                    $responseHeaders[$lower] = mb_substr($cleanValue, 0, 191, 'UTF-8');
                }
            }

            return strlen($header);
        };
        $options[CURLOPT_WRITEFUNCTION] = function ($handle, string $chunk) use (&$body, &$truncated): int {
            $remaining = $this->maxBytes - strlen($body);
            if (strlen($chunk) > $remaining) {
                $body .= substr($chunk, 0, $remaining);
                $truncated = true;

                return 0;
            }
            $body .= $chunk;

            return strlen($chunk);
        };
        if (! curl_setopt_array($curl, $options)) {
            throw new RuntimeException('Opsi transport ditolak.');
        }
        $success = curl_exec($curl);
        $status = curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
        $primary = curl_getinfo($curl, CURLINFO_PRIMARY_IP);
        $error = $truncated ? 'body_limit' : ($headersTooLarge ? 'header_limit' : ($success === false ? 'curl_'.curl_errno($curl) : null));
        if ($primary !== '' && inet_pton($primary) !== inet_pton($endpoint->ip)) {
            $body = '';
            $error = 'pin_mismatch';
        }

        return [
            'status' => $status ?: null,
            'body' => $body,
            'truncated' => $truncated,
            'error' => $error,
            'user_agent' => self::USER_AGENTS[$identity],
            'location' => $location,
            'content_type' => $contentType,
            'raw_content_type' => $rawContentType,
            'response_headers' => $responseHeaders,
        ];
    }
}
