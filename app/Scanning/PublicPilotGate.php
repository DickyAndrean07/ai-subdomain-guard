<?php

declare(strict_types=1);

namespace App\Scanning;

use App\Network\PublicHostPolicy;
use DateTimeImmutable;
use DomainException;

final class PublicPilotGate
{
    public function __construct(
        private readonly PublicNetworkConfigLoader $configLoader = new PublicNetworkConfigLoader,
    ) {}

    /** @return list<string> */
    public function issues(): array
    {
        $issues = [];
        $defaultConnection = (string) config('database.default');
        if (! app()->environment('local', 'testing')
            || config("database.connections.{$defaultConnection}.driver") !== 'sqlite'
            || config('scanning.reservations_enabled') !== true) {
            $issues[] = 'Runtime lokal SQLite dan reservasi wajib aktif.';
        }
        if (app()->configurationIsCached()) {
            $issues[] = 'Konfigurasi tidak boleh di-cache (config cache aktif) saat menjalankan pilot publik.';
        }
        $resolved = $this->configLoader->resolve();
        if ($resolved['config_error'] !== null) {
            $issues[] = $resolved['config_error'];
        }
        if ($resolved['enabled'] !== true) {
            $issues[] = 'Eksekusi publik dinonaktifkan.';
        }
        if ($resolved['transport_verified'] !== true) {
            $issues[] = 'Gate bukti keamanan T05 belum disetujui.';
        }
        $approval = $resolved['approval'];
        if (! is_array($approval)) {
            $issues[] = 'O-02: izin pilot belum dikonfigurasi.';

            return $issues;
        }
        $hosts = $approval['hosts'] ?? null;
        if (! is_array($hosts) || ! array_is_list($hosts) || count($hosts) < 5
            || count(array_unique($hosts, SORT_REGULAR)) !== count($hosts)
            || collect($hosts)->contains(fn ($host) => ! is_string($host) || ! (new PublicHostPolicy)->valid($host))) {
            $issues[] = 'O-02: diperlukan sedikitnya lima host literal unik.';
        }
        if (! is_string($approval['reference'] ?? null) || trim($approval['reference']) === ''
            || ($approval['method'] ?? null) !== 'GET' || ($approval['path'] ?? null) !== '/'
            || ($approval['port'] ?? null) !== 443 || ($approval['redirects'] ?? null) !== false
            || ($approval['private_evidence'] ?? null) !== true
            || ($approval['concurrency'] ?? null) !== 1 || ($approval['max_requests'] ?? null) !== 2
            || ! is_int($approval['delay_seconds'] ?? null)
            || $approval['delay_seconds'] < 2 || $approval['delay_seconds'] > 3600) {
            $issues[] = 'O-02: metode, laju, scope atau izin bukti tidak valid.';
        }
        $start = $this->utcTime($approval['starts_at'] ?? null);
        $end = $this->utcTime($approval['ends_at'] ?? null);
        if ($start === null || $end === null || $start >= $end || time() < $start || time() >= $end) {
            $issues[] = 'O-02: jendela izin belum aktif atau telah berakhir.';
        }

        return $issues;
    }

    public function assertReady(string $host): void
    {
        if ($this->issues() !== []) {
            throw new DomainException('Pilot publik diblokir oleh gate kesiapan.');
        }
        $approval = $this->configLoader->resolve()['approval'];
        if (! is_array($approval) || ! is_array($approval['hosts'] ?? null)) {
            throw new DomainException('Pilot publik diblokir oleh gate kesiapan.');
        }
        /** @var list<string> $hosts */
        $hosts = $approval['hosts'];
        (new PublicHostPolicy)->assertAllowed($host, $hosts);
        app(DatasetGuard::class)->assertMode('public');
    }

    private function utcTime(mixed $value): ?int
    {
        if (! is_string($value) || ! preg_match('/\A\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}Z\z/D', $value)) {
            return null;
        }
        $date = DateTimeImmutable::createFromFormat('!Y-m-d\\TH:i:s\\Z', $value, new \DateTimeZone('UTC'));

        return $date !== false && $date->format('Y-m-d\\TH:i:s\\Z') === $value ? $date->getTimestamp() : null;
    }
}
