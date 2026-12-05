<?php

declare(strict_types=1);

namespace App\Network;

use DomainException;

final class TargetEntryPolicy
{
    public const MAX_PATH_LENGTH = 255;

    public function __construct(
        private readonly PublicHostPolicy $hostPolicy = new PublicHostPolicy,
    ) {}

    /**
     * Parse either a canonical bare host (`mpp.gresikkab.go.id`) or a strict full HTTPS URL
     * (`https://mpp.gresikkab.go.id/layanan`) into separate host and canonical path values.
     *
     * @return array{host: string, path: string}
     */
    public function parseTargetInput(string $raw): array
    {
        $trimmed = trim($raw);
        if ($trimmed === '' || preg_match('/[\x00-\x20\x7F\\\\@?#]/', $trimmed) === 1) {
            throw new DomainException('Masukkan nama host valid (mis. mpp.gresikkab.go.id) atau URL HTTPS lengkap tanpa port, kredensial, query, atau fragment.');
        }

        if (str_contains($trimmed, '://')) {
            if (preg_match('/\Ahttps:\/\/([a-z0-9.-]+)(\/.*)?\z/iD', $trimmed, $matches) !== 1) {
                throw new DomainException('Hanya URL https:// tanpa port, kredensial, query, atau fragment yang diizinkan.');
            }

            $host = strtolower($matches[1]);
            if (! $this->hostPolicy->valid($host)) {
                throw new DomainException('Nama host pada URL target tidak valid.');
            }

            $path = $this->assertValidPath($matches[2] ?? '/');

            return [
                'host' => $host,
                'path' => $path,
            ];
        }

        if (str_contains($trimmed, ':') || str_contains($trimmed, '/')) {
            throw new DomainException('Untuk menyertakan path, gunakan URL HTTPS lengkap (contoh: https://mpp.gresikkab.go.id/layanan).');
        }

        $host = strtolower($trimmed);
        if (! $this->hostPolicy->valid($host)) {
            throw new DomainException('Masukkan nama host yang valid tanpa port, kredensial, atau karakter terlarang.');
        }

        return [
            'host' => $host,
            'path' => '/',
        ];
    }

    /**
     * Validate a canonical entry path (default `/`, e.g. `/layanan`, `/portal/`).
     * Rejects missing leading slash, traversal segments, double slashes, percent encoding,
     * dotfiles, whitespace, backslashes, query strings, fragments, and control characters.
     */
    public function assertValidPath(string $raw): string
    {
        if (strlen($raw) > self::MAX_PATH_LENGTH) {
            throw new DomainException('Path halaman utama terlalu panjang (maksimal 255 karakter).');
        }

        if ($raw === '/') {
            return '/';
        }

        if (! str_starts_with($raw, '/')
            || str_contains($raw, '//')
            || preg_match('/[\x00-\x20\x7F\\\\@?#%]/', $raw) === 1) {
            throw new DomainException('Path halaman utama harus diawali / dan tidak boleh mengandung query, fragment, encoding, spasi, atau segmen ambigu.');
        }

        if (preg_match('/\A\/(?:[A-Za-z0-9_-]+(?:\.[A-Za-z0-9_-]+)*)(?:\/[A-Za-z0-9_-]+(?:\.[A-Za-z0-9_-]+)*)*\/?\z/D', $raw) !== 1) {
            throw new DomainException('Path halaman utama memuat karakter atau segmen yang tidak diizinkan.');
        }

        return $raw;
    }

    public function normalizeOptionalPath(?string $raw): string
    {
        if ($raw === null) {
            return '/';
        }

        $trimmed = trim($raw);
        if ($trimmed === '') {
            return '/';
        }

        return $this->assertValidPath($trimmed);
    }

    public function normalizePathForHost(?string $raw, string $expectedHost): string
    {
        if ($raw === null) {
            return '/';
        }

        $trimmed = trim($raw);
        if ($trimmed === '') {
            return '/';
        }

        if (str_contains($trimmed, '://')) {
            $parsed = $this->parseTargetInput($trimmed);
            if ($parsed['host'] !== strtolower($expectedHost)) {
                throw new DomainException('URL harus menggunakan host yang sama ('.$expectedHost.'). Untuk host lain, tambahkan target baru.');
            }

            return $parsed['path'];
        }

        return $this->assertValidPath($trimmed);
    }
}
