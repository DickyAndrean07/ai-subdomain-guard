<?php

declare(strict_types=1);

namespace App\Scanning;

use App\Models\PublicScanSession;
use App\Models\PublicScheduleSetting;
use App\Network\PublicHostPolicy;
use App\Network\TargetEntryPolicy;
use Carbon\CarbonInterface;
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
        return $this->issuesForResolved($this->configLoader->resolve());
    }

    /**
     * @param  array{enabled: bool, transport_verified: bool, approval: array<string, mixed>|null, config_error: string|null}  $resolved
     * @return list<string>
     */
    private function issuesForResolved(array $resolved): array
    {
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
            $activeSession = $this->activeRiskAcceptedSessionForResolved($resolved);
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
        return $this->approvedDomainsFromApproval($this->configLoader->resolve()['approval']);
    }

    /**
     * @param  array<string, mixed>|null  $approval
     * @return list<string>
     */
    private function approvedDomainsFromApproval(?array $approval): array
    {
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
        return $this->activeRiskAcceptedSessionForResolved($this->configLoader->resolve());
    }

    /**
     * @param  array{enabled: bool, transport_verified: bool, approval: array<string, mixed>|null, config_error: string|null}  $resolved
     */
    private function activeRiskAcceptedSessionForResolved(array $resolved): ?PublicScanSession
    {
        $approval = $resolved['approval'];
        if ($resolved['enabled'] !== true || ! is_array($approval) || ! $this->isDomainScopeApproval($approval)) {
            return null;
        }

        $approvedDomains = $this->approvedDomainsFromApproval($approval);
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
            foreach ($this->approvedDomainsFromApproval($approval) as $domain) {
                if ($policy->isSubdomainOf($host, $domain)) {
                    return true;
                }
            }

            return false;
        }

        $hosts = $approval['hosts'] ?? null;

        return is_array($hosts) && $policy->valid($host) && in_array($host, $hosts, true);
    }

    /**
     * Validate readiness once and return the validated context (active session + approved domains)
     * so dispatchers do not repeatedly re-run OS ACL subprocesses for the same request.
     *
     * @return array{active_session: PublicScanSession|null, approved_domains: list<string>}
     */
    public function assertReadyAndSnapshot(string $host, string $path = '/'): array
    {
        $resolved = $this->configLoader->resolve();
        if ($this->issuesForResolved($resolved) !== []) {
            throw new DomainException('Pilot publik diblokir oleh gate kesiapan.');
        }

        $validatedPath = (new TargetEntryPolicy)->assertValidPath($path);

        $approval = $resolved['approval'];
        if (! is_array($approval)) {
            throw new DomainException('Pilot publik diblokir oleh gate kesiapan.');
        }

        $policy = new PublicHostPolicy;
        $approvedDomains = [];
        if ($this->isDomainScopeApproval($approval)) {
            $approvedDomains = $this->approvedDomainsFromApproval($approval);
            $policy->assertAllowedInDomains($host, $approvedDomains);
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

        return [
            'active_session' => $this->activeRiskAcceptedSessionForResolved($resolved),
            'approved_domains' => $approvedDomains,
        ];
    }

    public function assertReady(string $host, string $path = '/'): void
    {
        $this->assertReadyAndSnapshot($host, $path);
    }

    /**
     * Validate explicit unattended daily schedule contract from private config.
     *
     * @return list<string>
     */
    public function scheduledContractIssues(): array
    {
        $resolved = $this->configLoader->resolve();
        $issues = $this->baseRuntimeAndConfigIssues($resolved);
        $approval = $resolved['approval'];

        if (! is_array($approval) || ! $this->isDomainScopeApproval($approval)) {
            $issues[] = 'Persetujuan cakupan domain publik privat belum dikonfigurasi.';

            return $issues;
        }

        $issues = [...$issues, ...$this->domainScopeContractIssues($approval)];

        return [...$issues, ...$this->scheduledDailyBlockIssues($approval)];
    }

    /**
     * @return array{reference: string, max_days: int, max_targets_per_run: int, max_pages_per_run: int}|null
     */
    public function scheduledContract(): ?array
    {
        $resolved = $this->configLoader->resolve();
        $approval = $resolved['approval'];
        if (! is_array($approval) || ! $this->isDomainScopeApproval($approval)) {
            return null;
        }

        if ($this->scheduledDailyBlockIssues($approval) !== []) {
            return null;
        }

        /** @var array<string, mixed> $block */
        $block = $approval['scheduled_daily'];

        return [
            'reference' => trim((string) $block['reference']),
            'max_days' => (int) $block['max_days'],
            'max_targets_per_run' => (int) $block['max_targets_per_run'],
            'max_pages_per_run' => (int) $block['max_pages_per_run'],
        ];
    }

    public function hasActiveScheduledAuthorization(?CarbonInterface $moment = null): bool
    {
        if ($this->scheduledContractIssues() !== []) {
            return false;
        }

        return PublicScheduleSetting::activeAuthorized($moment) !== null;
    }

    /**
     * Separate fail-closed readiness gate for trigger='scheduled' (never bypasses manual 120-min session).
     *
     * @return array{setting: PublicScheduleSetting, approved_domains: list<string>, contract: array{reference: string, max_days: int, max_targets_per_run: int, max_pages_per_run: int}}
     */
    public function assertScheduledReadyAndSnapshot(string $host, string $path = '/', ?CarbonInterface $moment = null): array
    {
        $resolved = $this->configLoader->resolve();
        $approval = $resolved['approval'];
        $issues = $this->baseRuntimeAndConfigIssues($resolved);

        if (! is_array($approval) || ! $this->isDomainScopeApproval($approval)) {
            throw new DomainException('Jadwal publik otomatis diblokir: persetujuan cakupan domain publik belum dikonfigurasi.');
        }

        $issues = [
            ...$issues,
            ...$this->domainScopeContractIssues($approval),
            ...$this->scheduledDailyBlockIssues($approval),
        ];

        if ($issues !== []) {
            throw new DomainException('Jadwal publik otomatis diblokir oleh gate kesiapan.');
        }

        $setting = PublicScheduleSetting::activeAuthorized($moment);
        if ($setting === null) {
            throw new DomainException('Izin jadwal publik otomatis tidak aktif atau telah kedaluwarsa.');
        }

        (new TargetEntryPolicy)->assertValidPath($path);
        $approvedDomains = $this->approvedDomainsFromApproval($approval);
        (new PublicHostPolicy)->assertAllowedInDomains($host, $approvedDomains);
        app(DatasetGuard::class)->assertMode('public');

        /** @var array<string, mixed> $block */
        $block = $approval['scheduled_daily'];

        return [
            'setting' => $setting,
            'approved_domains' => $approvedDomains,
            'contract' => [
                'reference' => trim((string) $block['reference']),
                'max_days' => (int) $block['max_days'],
                'max_targets_per_run' => (int) $block['max_targets_per_run'],
                'max_pages_per_run' => (int) $block['max_pages_per_run'],
            ],
        ];
    }

    public function assertScheduledReady(string $host, string $path = '/', ?CarbonInterface $moment = null): void
    {
        $this->assertScheduledReadyAndSnapshot($host, $path, $moment);
    }

    public function assertReadyForTrigger(string $trigger, string $host, string $path = '/'): void
    {
        if ($trigger === 'scheduled') {
            $this->assertScheduledReady($host, $path);

            return;
        }

        if ($trigger === 'manual') {
            $this->assertReady($host, $path);

            return;
        }

        throw new DomainException('Pemicu pemeriksaan publik tidak dikenali.');
    }

    /**
     * Strict pre-socket I/O authorization bound to the exact trigger ('manual' or 'scheduled').
     * Never falls back from one authorization gate to the other.
     */
    public function assertTransportAuthorizedForTrigger(string $trigger, string $host, string $path = '/'): void
    {
        $resolved = $this->configLoader->resolve();
        if ($resolved['enabled'] !== true) {
            throw new DomainException('Transport publik dinonaktifkan.');
        }

        if ($trigger === 'manual') {
            $manualAllowed = $resolved['transport_verified'] === true
                || $this->activeRiskAcceptedSessionForResolved($resolved) !== null;
            if (! $manualAllowed) {
                throw new DomainException('Sesi scan publik manual tidak aktif atau telah kedaluwarsa.');
            }
            $this->assertReady($host, $path);

            return;
        }

        if ($trigger === 'scheduled') {
            if (PublicScheduleSetting::activeAuthorized() === null) {
                throw new DomainException('Izin jadwal publik otomatis tidak aktif atau telah kedaluwarsa.');
            }
            $this->assertScheduledReady($host, $path);

            return;
        }

        throw new DomainException('Pemicu transport publik tidak dikenali.');
    }

    /**
     * @param  array<string, mixed>  $approval
     * @return list<string>
     */
    private function scheduledDailyBlockIssues(array $approval): array
    {
        $block = $approval['scheduled_daily'] ?? null;
        if (! is_array($block) || ($block['allowed'] ?? null) !== true) {
            return ['Persetujuan jadwal harian tanpa operator (scheduled_daily.allowed=true) belum diaktifkan pada konfigurasi privat.'];
        }

        $issues = [];
        if (! is_string($block['reference'] ?? null) || trim($block['reference']) === '') {
            $issues[] = 'Referensi persetujuan jadwal harian tanpa operator wajib diisi.';
        }
        if (! is_int($block['max_days'] ?? null) || $block['max_days'] < 1 || $block['max_days'] > 90) {
            $issues[] = 'Batas masa berlaku izin jadwal harian (max_days) tidak valid (1 sampai 90 hari).';
        }
        if (! is_int($block['max_targets_per_run'] ?? null) || $block['max_targets_per_run'] < 1 || $block['max_targets_per_run'] > 200) {
            $issues[] = 'Batas maksimum target per siklus harian (max_targets_per_run) tidak valid.';
        }
        if (! is_int($block['max_pages_per_run'] ?? null) || $block['max_pages_per_run'] < 1 || $block['max_pages_per_run'] > 1000) {
            $issues[] = 'Batas maksimum halaman per siklus harian (max_pages_per_run) tidak valid.';
        }

        return $issues;
    }

    /**
     * Single-pass UI context snapshot so GET /targets and GET /targets/{id} run config/ACL validation once.
     *
     * @return array{
     *     activePublicSession: PublicScanSession|null,
     *     publicScopeDomains: list<string>,
     *     publicPreSessionIssues: list<string>,
     *     publicMaxSessionMinutes: int,
     *     targetInPublicScope: bool
     * }
     */
    public function uiSnapshot(?string $targetHost = null): array
    {
        $resolved = $this->configLoader->resolve();
        $approval = $resolved['approval'];
        $approvedDomains = $this->approvedDomainsFromApproval($approval);

        $preIssues = $this->baseRuntimeAndConfigIssues($resolved);
        if (! is_array($approval) || ! $this->isDomainScopeApproval($approval)) {
            $preIssues[] = 'Persetujuan cakupan domain publik privat belum dikonfigurasi.';
        } else {
            $preIssues = [...$preIssues, ...$this->domainScopeContractIssues($approval)];
        }

        $maxMinutes = is_array($approval) && is_int($approval['max_session_minutes'] ?? null)
            ? max(1, min(self::MAX_SESSION_MINUTES, $approval['max_session_minutes']))
            : self::MAX_SESSION_MINUTES;

        $inScope = false;
        if ($targetHost !== null && is_array($approval)) {
            $policy = new PublicHostPolicy;
            if ($this->isDomainScopeApproval($approval)) {
                foreach ($approvedDomains as $domain) {
                    if ($policy->isSubdomainOf($targetHost, $domain)) {
                        $inScope = true;
                        break;
                    }
                }
            } else {
                $hosts = $approval['hosts'] ?? null;
                $inScope = is_array($hosts) && $policy->valid($targetHost) && in_array($targetHost, $hosts, true);
            }
        }

        return [
            'activePublicSession' => $this->activeRiskAcceptedSessionForResolved($resolved),
            'publicScopeDomains' => $approvedDomains,
            'publicPreSessionIssues' => $preIssues,
            'publicMaxSessionMinutes' => $maxMinutes,
            'targetInPublicScope' => $inScope,
        ];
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
