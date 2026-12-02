<?php

declare(strict_types=1);

namespace App\Network;

final class RedirectLocation
{
    public static function sanitize(string $value): string
    {
        $value = trim($value, " \t\r\n");
        if ($value === '' || strlen($value) > 2048
            || preg_match('/[\x00-\x20\x7f\\\\]/', $value)
            || preg_match('/%(?:0[0-9a-f]|1[0-9a-f]|7f|5c)/i', $value)) {
            return '[redacted]';
        }
        if (str_starts_with($value, '/') && ! str_starts_with($value, '//')) {
            return substr($value, 0, strcspn($value, '?#'));
        }
        if (! filter_var($value, FILTER_VALIDATE_URL)) {
            return '[redacted]';
        }
        $parts = parse_url($value);
        if ($parts === false || ! in_array(strtolower($parts['scheme'] ?? ''), ['http', 'https'], true) || empty($parts['host'])) {
            return '[redacted]';
        }

        return strtolower($parts['scheme']).'://'.$parts['host']
            .(isset($parts['port']) ? ':'.$parts['port'] : '').($parts['path'] ?? '');
    }
}
