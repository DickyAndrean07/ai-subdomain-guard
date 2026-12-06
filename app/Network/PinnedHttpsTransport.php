<?php

declare(strict_types=1);

namespace App\Network;

use App\Scanning\PublicNetworkConfigLoader;
use App\Scanning\PublicPilotGate;
use DomainException;
use RuntimeException;

final class PinnedHttpsTransport implements HttpsFetcher
{
    private const USER_AGENTS = [
        'regular_user' => 'AI-Subdomain-Guard/1.0 (regular visitor)',
        'bot_simulated' => 'AI-Subdomain-Guard/1.0 (Googlebot simulation; not Googlebot)',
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
            CURLOPT_HTTPHEADER => ['Accept: text/html', 'Accept-Encoding: identity', 'Connection: close'],
            // Fresh handle: no cookie engine, auth, operator headers or redirect state.
        ] + ($endpoint->caFile !== null ? [CURLOPT_CAINFO => $endpoint->caFile] : []);
    }

    public function fetch(HttpsEndpoint $endpoint, string $identity): array
    {
        if (! $endpoint->fixture) {
            $resolved = app(PublicNetworkConfigLoader::class)->resolve();
            $pilotGate = app(PublicPilotGate::class);
            $transportAllowed = $resolved['transport_verified'] === true
                || $pilotGate->hasActiveRiskAcceptedSession()
                || $pilotGate->hasActiveScheduledAuthorization();
            if (app()->environment('testing') || getenv('GUARD_TEST_NETWORK') === '1'
                || $resolved['enabled'] !== true || ! $transportAllowed) {
                throw new DomainException('Transport publik dinonaktifkan.');
            }
        }
        if ($endpoint->fixture && ! app()->environment('testing')) {
            throw new DomainException('TLS fixture hanya untuk testing.');
        }
        if (! $endpoint->fixture) {
            app(PublicPilotGate::class)->assertTransportAllowed($endpoint->host, $endpoint->path);
        }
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
        $contentTypeCount = 0;
        $options[CURLOPT_HEADERFUNCTION] = static function ($handle, string $header) use (&$headerBytes, &$headersTooLarge, &$location, &$contentType, &$contentTypeCount): int {
            $headerBytes += strlen($header);
            if ($headerBytes > 65536) {
                $headersTooLarge = true;

                return 0;
            }
            if (strncasecmp($header, 'HTTP/', 5) === 0) {
                $location = null;
                $contentType = null;
                $contentTypeCount = 0;
            } elseif (strncasecmp($header, 'Location:', 9) === 0) {
                $location = RedirectLocation::sanitize(substr($header, 9));
            } elseif (strncasecmp($header, 'Content-Type:', 13) === 0) {
                $contentTypeCount++;
                $contentType = $contentTypeCount === 1
                    && preg_match('/\A[ \t]*text\/html(?:[ \t]*;[ \t]*charset[ \t]*=[ \t]*(?:utf-8|"utf-8"))?[ \t]*\r?\n\z/iD', substr($header, 13))
                    ? 'text/html; charset=utf-8' : null;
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

        return ['status' => $status ?: null, 'body' => $body, 'truncated' => $truncated,
            'error' => $error, 'user_agent' => self::USER_AGENTS[$identity],
            'location' => $location, 'content_type' => $contentType];
    }
}
