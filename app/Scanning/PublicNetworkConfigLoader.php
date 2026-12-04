<?php

declare(strict_types=1);

namespace App\Scanning;

use Symfony\Component\Process\Process;
use Throwable;

final class PublicNetworkConfigLoader
{
    public const ENV_KEY = 'PUBLIC_NETWORK_CONFIG_FILE';

    public const MAX_BYTES = 65536;

    /** @var list<string> */
    private const ALLOWED_TOP_LEVEL_KEYS = ['enabled', 'transport_verified', 'approval'];

    public function __construct(
        private readonly PrivatePathGuard $privacyGuard = new PrivatePathGuard,
    ) {}

    /**
     * Resolve effective public-network configuration at runtime.
     *
     * Shipped config/public-network.php stays literal false/false/null so `php artisan config:cache`
     * can never serialize enabled=true or private O-02 approval data into bootstrap/cache/config.php.
     *
     * @return array{enabled: bool, transport_verified: bool, approval: array<string, mixed>|null, config_error: string|null}
     */
    public function resolve(): array
    {
        $baseEnabled = config('public-network.enabled') === true;
        $baseVerified = config('public-network.transport_verified') === true;
        $rawBaseApproval = config('public-network.approval');
        $baseApproval = is_array($rawBaseApproval) && ! array_is_list($rawBaseApproval) ? $rawBaseApproval : null;
        $rawBaseError = config('public-network.config_error');
        $baseError = is_string($rawBaseError) && trim($rawBaseError) !== '' ? $rawBaseError : null;

        // Preserve explicit in-memory config()->set(...) overrides used by isolated Pest tests.
        if (app()->environment('testing')
            && ($baseEnabled || $baseVerified || $baseApproval !== null || $baseError !== null)) {
            return [
                'enabled' => $baseEnabled,
                'transport_verified' => $baseVerified,
                'approval' => $baseApproval,
                'config_error' => $baseError,
            ];
        }

        $configuredPath = $this->configuredFilePath();
        if ($configuredPath === null) {
            return $this->closed($baseError);
        }

        if (app()->configurationIsCached()) {
            return $this->closed('Konfigurasi pilot publik ditolak saat config cache aktif.');
        }

        if (app()->environment('testing') || $this->isGuardTestNetworkActive() || ! app()->environment('local')) {
            return $this->closed('File konfigurasi pilot hanya diizinkan pada runtime local di luar mode pengujian.');
        }

        return $this->loadFromFile($configuredPath);
    }

    /**
     * Load and strictly validate an external private pilot JSON file (fail-closed, zero secret/path leak).
     *
     * @return array{enabled: bool, transport_verified: bool, approval: array<string, mixed>|null, config_error: string|null}
     */
    public function loadFromFile(string $path): array
    {
        $trimmed = trim($path);
        if ($trimmed === '' || str_contains($trimmed, "\0") || ! str_ends_with(strtolower($trimmed), '.json')) {
            return $this->closed('File konfigurasi pilot harus berupa file JSON lokal yang valid.');
        }

        try {
            $this->privacyGuard->assertPrivateFile($trimmed);
        } catch (Throwable) {
            return $this->closed('File konfigurasi pilot ditolak oleh pemeriksaan lokasi atau ACL privat.');
        }

        $realPath = realpath($trimmed);
        if ($realPath === false || ! is_file($realPath)) {
            return $this->closed('File konfigurasi pilot tidak dapat diverifikasi.');
        }

        if (! $this->isSafeFromGitTracking($realPath)) {
            return $this->closed('File konfigurasi pilot harus diabaikan Git dan tidak boleh terlacak di repositori.');
        }

        $size = @filesize($realPath);
        if ($size === false || $size <= 0 || $size > self::MAX_BYTES) {
            return $this->closed('Ukuran file konfigurasi pilot tidak valid atau melebihi batas 64 KiB.');
        }

        $raw = @file_get_contents($realPath);
        if (! is_string($raw)) {
            return $this->closed('File konfigurasi pilot tidak dapat dibaca.');
        }

        try {
            $decoded = json_decode($raw, true, 16, JSON_THROW_ON_ERROR);
        } catch (Throwable) {
            return $this->closed('Format JSON file konfigurasi pilot tidak valid.');
        }

        if (! is_array($decoded) || array_is_list($decoded)) {
            return $this->closed('Struktur root file konfigurasi pilot harus berupa objek JSON.');
        }

        foreach (array_keys($decoded) as $key) {
            if (! is_string($key) || ! in_array($key, self::ALLOWED_TOP_LEVEL_KEYS, true)) {
                return $this->closed('File konfigurasi pilot memuat field yang tidak diizinkan.');
            }
        }

        if (! array_key_exists('enabled', $decoded)
            || ! array_key_exists('transport_verified', $decoded)
            || ! array_key_exists('approval', $decoded)) {
            return $this->closed('File konfigurasi pilot wajib memuat field enabled, transport_verified, dan approval.');
        }

        if (! is_bool($decoded['enabled']) || ! is_bool($decoded['transport_verified'])) {
            return $this->closed('Field enabled dan transport_verified wajib bertipe boolean ketat.');
        }

        $approval = $decoded['approval'];
        $typedApproval = null;
        if ($approval !== null) {
            if (! is_array($approval) || array_is_list($approval)) {
                return $this->closed('Field approval wajib bernilai null atau objek JSON.');
            }
            $typedApproval = [];
            foreach ($approval as $approvalKey => $approvalValue) {
                if (! is_string($approvalKey)) {
                    return $this->closed('Field approval wajib berupa objek JSON dengan key string.');
                }
                $typedApproval[$approvalKey] = $approvalValue;
            }
        }

        return [
            'enabled' => $decoded['enabled'],
            'transport_verified' => $decoded['transport_verified'],
            'approval' => $typedApproval,
            'config_error' => null,
        ];
    }

    /**
     * @return array{enabled: bool, transport_verified: bool, approval: array<string, mixed>|null, config_error: string|null}
     */
    private function closed(?string $error = null): array
    {
        return [
            'enabled' => false,
            'transport_verified' => false,
            'approval' => null,
            'config_error' => $error,
        ];
    }

    private function configuredFilePath(): ?string
    {
        $candidates = [
            $_SERVER[self::ENV_KEY] ?? null,
            $_ENV[self::ENV_KEY] ?? null,
            getenv(self::ENV_KEY),
        ];

        foreach ($candidates as $value) {
            if (is_string($value) && trim($value) !== '') {
                return trim($value);
            }
        }

        return null;
    }

    private function isGuardTestNetworkActive(): bool
    {
        return ($_SERVER['GUARD_TEST_NETWORK'] ?? null) === '1'
            || ($_ENV['GUARD_TEST_NETWORK'] ?? null) === '1'
            || getenv('GUARD_TEST_NETWORK') === '1';
    }

    private function isSafeFromGitTracking(string $realFilePath): bool
    {
        $repoReal = realpath(base_path());
        if ($repoReal === false) {
            return false;
        }

        $normalizedFile = DatasetGuard::normalizePathString($realFilePath);
        $normalizedRepo = rtrim(DatasetGuard::normalizePathString($repoReal), '/');

        // Outside the repository working tree: cannot be committed to this repo's Git.
        if ($normalizedFile !== $normalizedRepo && ! str_starts_with($normalizedFile, $normalizedRepo.'/')) {
            return true;
        }

        // Preserve original filesystem case for git ls-files/check-ignore on case-sensitive indexes.
        $rawFile = str_replace('\\', '/', $realFilePath);
        $rawRepo = rtrim(str_replace('\\', '/', $repoReal), '/');
        $relativePath = substr($rawFile, strlen($rawRepo) + 1);
        if ($relativePath === '' || str_starts_with(strtolower($relativePath), '.git/')) {
            return false;
        }

        try {
            $lsFiles = new Process(['git', 'ls-files', '--error-unmatch', '--', $relativePath], $repoReal);
            $lsFiles->setTimeout(5.0);
            $lsFiles->run();
            if ($lsFiles->getExitCode() === 0) {
                return false;
            }

            $checkIgnore = new Process(['git', 'check-ignore', '-q', '--', $relativePath], $repoReal);
            $checkIgnore->setTimeout(5.0);
            $checkIgnore->run();

            return $checkIgnore->getExitCode() === 0;
        } catch (Throwable) {
            return false;
        }
    }
}
