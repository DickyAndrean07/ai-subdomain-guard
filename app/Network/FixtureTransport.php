<?php

declare(strict_types=1);

namespace App\Network;

use InvalidArgumentException;
use RuntimeException;

/** A single, explicitly configured loopback endpoint. Public transport is not implemented. */
final class FixtureTransport implements FixtureFetcher
{
    private const USER_AGENTS = [
        'regular_user' => 'AI-Subdomain-Guard-Fixture/1.0 (regular visitor)',
        'bot_simulated' => 'AI-Subdomain-Guard-Fixture/1.0 (Googlebot simulation; not Googlebot)',
    ];

    private string $url;

    public function __construct(
        ?string $host,
        int|string|null $port,
        ?string $path,
        private int $maxBytes = 2097152,
        private int $connectTimeout = 5,
        private int $timeout = 15,
    ) {
        $this->assertEnvironment();
        if (! in_array($host, ['127.0.0.1', '::1'], true)
            || ! is_numeric($port) || ! preg_match('/^[0-9]+$/D', (string) $port)
            || (int) $port < 1 || (int) $port > 65535
            || $path === null || ! preg_match('~^/(?:[a-zA-Z0-9_-]+(?:/[a-zA-Z0-9_-]+)*)?$~D', $path)
            || $maxBytes < 1 || $maxBytes > 2097152
            || $connectTimeout < 1 || $connectTimeout > 5
            || $timeout < 1 || $timeout > 15 || $connectTimeout > $timeout) {
            throw new InvalidArgumentException('Invalid fixture transport configuration.');
        }

        $this->url = 'http://'.($host === '::1' ? '[::1]' : $host).':'.(int) $port.$path;
    }

    public function url(): string
    {
        return $this->url;
    }

    /** @return array{status: int|null, body: string, truncated: bool, error: string|null, user_agent: string, location: string|null, content_type: string|null} */
    public function fetch(string $mode, string $url, string $identity): array
    {
        $this->assertEnvironment();
        if ($mode !== 'fixture' || $url !== $this->url || ! isset(self::USER_AGENTS[$identity])) {
            throw new InvalidArgumentException('Only the configured fixture endpoint and fixed identities are permitted; public transport is blocked.');
        }
        $userAgent = self::USER_AGENTS[$identity];

        $curl = curl_init($this->url);
        if ($curl === false) {
            throw new RuntimeException('Could not initialize fixture transport.');
        }

        $body = '';
        $truncated = false;
        $headerBytes = 0;
        $headersTooLarge = false;
        $location = null;
        $contentType = null;
        $contentTypeCount = 0;
        curl_setopt_array($curl, [
            CURLOPT_PROXY => '',
            CURLOPT_NOPROXY => '*',
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_MAXREDIRS => 0,
            CURLOPT_PROTOCOLS => CURLPROTO_HTTP,
            CURLOPT_CONNECTTIMEOUT => $this->connectTimeout,
            CURLOPT_TIMEOUT => $this->timeout,
            CURLOPT_HTTPGET => true,
            CURLOPT_USERAGENT => $userAgent,
            CURLOPT_HEADERFUNCTION => static function ($handle, string $header) use (&$headerBytes, &$headersTooLarge, &$location, &$contentType, &$contentTypeCount): int {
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
                    $location = self::sanitizeLocation(substr($header, 9));
                } elseif (strncasecmp($header, 'Content-Type:', 13) === 0) {
                    $contentTypeCount++;
                    $contentType = $contentTypeCount === 1 && preg_match('/\A[ \t]*text\/html[ \t]*;[ \t]*charset[ \t]*=[ \t]*(?:utf-8|"utf-8")[ \t]*\r?\n\z/iD', substr($header, 13))
                        ? 'text/html; charset=utf-8' : null;
                }

                return strlen($header);
            },
            CURLOPT_WRITEFUNCTION => function ($handle, string $chunk) use (&$body, &$truncated): int {
                $remaining = $this->maxBytes - strlen($body);
                if (strlen($chunk) > $remaining) {
                    $body .= substr($chunk, 0, $remaining);
                    $truncated = true;

                    return 0;
                }
                $body .= $chunk;

                return strlen($chunk);
            },
        ]);

        $success = curl_exec($curl);
        $status = curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
        $error = $truncated ? 'body_limit' : ($headersTooLarge ? 'header_limit' : ($success === false ? 'curl_'.curl_errno($curl) : null));

        return ['status' => $status ?: null, 'body' => $body, 'truncated' => $truncated, 'error' => $error, 'user_agent' => $userAgent, 'location' => $location, 'content_type' => $contentType];
    }

    private static function sanitizeLocation(string $value): string
    {
        $value = trim($value, " \t\r\n");
        if ($value === '' || preg_match('/[\x00-\x20\x7f\\\\]/', $value)) {
            return '[redacted]';
        }

        if (str_starts_with($value, '/') && ! str_starts_with($value, '//')) {
            return preg_split('/[?#]/', $value, 2)[0];
        }

        if (! filter_var($value, FILTER_VALIDATE_URL)) {
            return '[redacted]';
        }
        $parts = parse_url($value);
        if ($parts === false || ! in_array(strtolower($parts['scheme'] ?? ''), ['http', 'https'], true) || empty($parts['host'])) {
            return '[redacted]';
        }

        return $parts['scheme'].'://'.$parts['host']
            .(isset($parts['port']) ? ':'.$parts['port'] : '')
            .($parts['path'] ?? '');
    }

    private function assertEnvironment(): void
    {
        if (! app()->environment('local', 'testing')) {
            throw new RuntimeException('Fixture transport is restricted to local and testing environments.');
        }
    }
}
