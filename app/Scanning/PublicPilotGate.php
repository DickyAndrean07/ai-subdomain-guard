<?php

declare(strict_types=1);

namespace App\Scanning;

use App\Models\PublicScanSession;
use App\Network\PublicHostPolicy;
use App\Network\TargetEntryPolicy;
use DateTimeImmutable;
use DomainException;
use Illuminate\Support\Facades\Schema;

final class PublicPilotGate
{
    public const MAX_SESSION_MINUTES = 120;

    public function __construct(
        private readonly PublicNetworkConfigLoader $configLoader = new PublicNetworkConfigLoader,
    ) {}

    /** @return list<string> */
    public function issues(): array
    {
        $resolved = $this->configLoader->resolve();
        $approval = $resolved['approval'];
        $domainMode = $this->isDomainScopeApproval($approval);

        $issues = $this->baseRuntimeAndConfigIssues($resolved);

        if (! is_array($approval)) {
            if ($resolved['transport_verified'] !== true) {
                $issues[] = 'Gate bukti keamanan T05 belum disetujui.';
            }
            $issues[] = 'O-02: izin pilot belum dikonfigurasi.';

            return $issues;
        }

        if ($domainMode) {
            $issues = [...$issues, ...$this->domainScopeContractIssues($approval)];
            $activeSession = $this->activeRiskAcceptedSession();
            if ($activeSession === null) {
                $issues[] = 'Sesi scan publik terbatas dengan penerimaan risiko operator belum aktif atau telah berakhir.';
            }

            return $issues;
        }

        if ($resolved['transport_verified'] !== true) {
            $issues[] = 'Gate bukti keamanan T05 belum disetujui.';
        }

        $hosts = $approval['hosts'] ?? null;
        if (! is_array($hosts) || ! array_is_list($hosts) || count($hosts) < 5
            || count(array_unique($hosts, SORT_REGULAR)) !== count($hosts)
            || collect($hosts)->contains(fn ($host) => ! is_string($host) || ! (new PublicHostPolicy)->valid($host))) {
            $issues[] = 'O-02: diperlukan sedikitnya lima host literal unik.';
        }

        if (! $this->hasValidCommonContract($approval)) {
            $issues[] = 'O-02: metode, laju, scope atau izin bukti tidak valid.';
        }

        $start = $this->utcTime($approval['starts_at'] ?? null);
        $end = $this->utcTime($approval['ends_at'] ?? null);
        if ($start === null || $end === null || $start >= $end || time() < $start || time() >= $end) {
            $issues[] = 'O-02: jendela izin belum aktif atau telah berakhir.';
        }

        return $issues;
    }

    /**
     * Validate runtime and private domain-scope approval contract before starting a UI scan session.
     *
     * @return list<string>
     */
    public function domainScopePreSessionIssues(): array
    {
        $resolved = $this->configLoader->resolve();
        $approval = $resolved['approval'];
        $issues = $this->baseRuntimeAndConfigIssues($resolved);

        if (! is_array($approval) || ! $this->isDomainScopeApproval($approval)) {
            $issues[] = 'Persetujuan cakupan domain publik privat belum dikonfigurasi.';

            return $issues;
        }

        return [...$issues, ...$this->domainScopeContractIssues($approval)];
    }

    /**
     * @return list<string>
     */
    public function approvedDomains(): array
    {
        $approval = $this->configLoader->resolve()['approval'];
        if (! is_array($approval) || ! $this->isDomainScopeApproval($approval)) {
            return [];
        }

        $domains = $approval['allowed_domains'] ?? null;
        if (! is_array($domains) || ! array_is_list($domains)) {
            return [];
        }

        $policy = new PublicHostPolicy;
        $valid = [];
        foreach ($domains as $domain) {
            if (is_string($domain) && $policy->validBaseDomain($domain)) {
                $valid[] = $domain;
            }
        }

        return $valid;
    }

    public function maxSessionMinutes(): int
    {
        $approval = $this->configLoader->resolve()['approval'];
        if (is_array($approval) && is_int($approval['max_session_minutes'] ?? null)) {
            return max(1, min(self::MAX_SESSION_MINUTES, $approval['max_session_minutes']));
        }

        return self::MAX_SESSION_MINUTES;
    }

    public function activeRiskAcceptedSession(): ?PublicScanSession
    {
        $resolved = $this->configLoader->resolve();
        $approval = $resolved['approval'];
        if ($resolved['enabled'] !== true || ! is_array($approval) || ! $this->isDomainScopeApproval($approval)) {
            return null;
        }

        $approvedDomains = $this->approvedDomains();
        if ($approvedDomains === []) {
            return null;
        }

        if (! Schema::hasTable('public_scan_sessions')) {
            return null;
        }

        $session = PublicScanSession::activeLatest();
        if ($session === null) {
            return null;
        }

        $sessionDomains = $session->scope_domains;
        if ($sessionDomains === []) {
            return null;
        }

        sort($approvedDomains);
        $sortedSession = $sessionDomains;
        sort($sortedSession);

        return $sortedSession === $approvedDomains ? $session : null;
    }

    public function hasActiveRiskAcceptedSession(): bool
    {
        return $this->activeRiskAcceptedSession() !== null;
    }

    public function isHostWithinConfiguredScope(string $host): bool
    {
        $approval = $this->configLoader->resolve()['approval'];
        if (! is_array($approval)) {
            return false;
        }

        $policy = new PublicHostPolicy;
        if ($this->isDomainScopeApproval($approval)) {
            foreach ($this->approvedDomains() as $domain) {
                if ($policy->isSubdomainOf($host, $domain)) {
                    return true;
                }
            }

            return false;
        }

        $hosts = $approval['hosts'] ?? null;

        return is_array($hosts) && $policy->valid($host) && in_array($host, $hosts, true);
    }

    public function assertReady(string $host, string $path = '/'): void
    {
        if ($this->issues() !== []) {
            throw new DomainException('Pilot publik diblokir oleh gate kesiapan.');
        }

        $validatedPath = (new TargetEntryPolicy)->assertValidPath($path);

        $approval = $this->configLoader->resolve()['approval'];
        if (! is_array($approval)) {
            throw new DomainException('Pilot publik diblokir oleh gate kesiapan.');
        }

        $policy = new PublicHostPolicy;
        if ($this->isDomainScopeApproval($approval)) {
            $policy->assertAllowedInDomains($host, $this->approvedDomains());
        } else {
            if ($validatedPath !== '/') {
                throw new DomainException('Mode pilot host literal hanya mengizinkan path beranda /.');
            }
            if (! is_array($approval['hosts'] ?? null)) {
                throw new DomainException('Pilot publik diblokir oleh gate kesiapan.');
            }
            /** @var list<string> $hosts */
            $hosts = $approval['hosts'];
            $policy->assertAllowed($host, $hosts);
        }

        app(DatasetGuard::class)->assertMode('public');
    }

    /**
     * @param  array<string, mixed>|null  $approval
     */
    public function isDomainScopeApproval(?array $approval): bool
    {
        return is_array($approval)
            && array_key_exists('allowed_domains', $approval)
            && ! array_key_exists('hosts', $approval);
    }

    /**
     * @param  array{enabled: bool, transport_verified: bool, approval: array<string, mixed>|null, config_error: string|null}  $resolved
     * @return list<string>
     */
    private function baseRuntimeAndConfigIssues(array $resolved): array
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
        if ($resolved['config_error'] !== null) {
            $issues[] = $resolved['config_error'];
        }
        if ($resolved['enabled'] !== true) {
            $issues[] = 'Eksekusi publik dinonaktifkan.';
        }

        return $issues;
    }

    /**
     * @param  array<string, mixed>  $approval
     * @return list<string>
     */
    private function domainScopeContractIssues(array $approval): array
    {
        $issues = [];
        $domains = $approval['allowed_domains'] ?? null;
        $policy = new PublicHostPolicy;
        if (! is_array($domains) || ! array_is_list($domains) || $domains === []
            || count(array_unique($domains, SORT_REGULAR)) !== count($domains)
            || collect($domains)->contains(fn ($domain) => ! is_string($domain) || ! $policy->validBaseDomain($domain))) {
            $issues[] = 'Cakupan domain publik tidak valid (wajib daftar domain dasar kanonis tanpa wildcard).';
        }

        if (! $this->hasValidCommonContract($approval)) {
            $issues[] = 'O-02: metode, laju, scope atau izin bukti tidak valid.';
        }

        if (array_key_exists('max_session_minutes', $approval)
            && (! is_int($approval['max_session_minutes'])
                || $approval['max_session_minutes'] < 1
                || $approval['max_session_minutes'] > self::MAX_SESSION_MINUTES)) {
            $issues[] = 'Batas durasi sesi scan publik tidak valid (1 sampai 120 menit).';
        }

        return $issues;
    }

    /**
     * @param  array<string, mixed>  $approval
     */
    private function hasValidCommonContract(array $approval): bool
    {
        return is_string($approval['reference'] ?? null) && trim($approval['reference']) !== ''
            && ($approval['method'] ?? null) === 'GET'
            && ($approval['path'] ?? null) === '/'
            && ($approval['port'] ?? null) === 443
            && ($approval['redirects'] ?? null) === false
            && ($approval['private_evidence'] ?? null) === true
            && ($approval['concurrency'] ?? null) === 1
            && ($approval['max_requests'] ?? null) === 2
            && is_int($approval['delay_seconds'] ?? null)
            && $approval['delay_seconds'] >= 2
            && $approval['delay_seconds'] <= 3600;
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
