<?php

declare(strict_types=1);

namespace App\Scanning;

use DomainException;
use Illuminate\Database\Connection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

final class DatasetGuard
{
    public const PROVENANCE_EXPLICIT_FRESH_PUBLIC = 'explicit_fresh_public';

    public const PROVENANCE_FIXTURE_MIGRATION = 'fixture_migration';

    public const PROVENANCE_AMBIGUOUS_EXISTING = 'ambiguous_existing';

    private PrivatePathGuard $privacyGuard;

    public function __construct(?PrivatePathGuard $privacyGuard = null)
    {
        $this->privacyGuard = $privacyGuard ?? new PrivatePathGuard;
    }

    public function assertMode(string $mode, ?string $connection = null): void
    {
        $issue = $this->diagnose($mode, $connection);
        if ($issue !== null) {
            throw new DomainException($issue);
        }
    }

    public function diagnose(string $mode, ?string $connection = null): ?string
    {
        if (! in_array($mode, ['fixture', 'public'], true)) {
            return 'Dataset fixture dan publik harus terpisah.';
        }

        if (config('scanning.dataset') !== $mode) {
            return 'Konfigurasi SCANNING_DATASET tidak cocok dengan mode dataset yang diminta.';
        }

        $db = $this->connection($connection);
        $connectionName = $db->getName();

        if (! Schema::connection($connectionName)->hasTable('scan_dataset')) {
            return 'Marker dataset tidak tersedia pada database aktif.';
        }

        if ($db->table('scan_dataset')->count() !== 1) {
            return 'Marker dataset tidak valid atau ambigu.';
        }

        $storedMode = $db->table('scan_dataset')->where('id', 1)->value('mode');
        if ($storedMode !== $mode) {
            return 'Dataset fixture dan publik harus terpisah.';
        }

        $hasBootstrap = Schema::connection($connectionName)->hasTable('scan_dataset_bootstrap');

        if ($mode === 'fixture') {
            if (! $hasBootstrap) {
                return null;
            }

            if ($db->table('scan_dataset_bootstrap')->count() !== 1) {
                return 'Bukti bootstrap dataset tidak valid atau ambigu.';
            }

            $bootstrap = $db->table('scan_dataset_bootstrap')->where('id', 1)->first(['mode', 'provenance']);
            if ($bootstrap === null
                || $bootstrap->mode !== 'fixture'
                || $bootstrap->provenance !== self::PROVENANCE_FIXTURE_MIGRATION) {
                return 'Status bootstrap dataset tidak cocok dengan mode fixture.';
            }

            return null;
        }

        // Mode public: strictly fail-closed on SQLite without DB_URL and with explicit pre-migration bootstrap proof.
        if ($db->getDriverName() !== 'sqlite') {
            return 'Dataset publik memerlukan koneksi SQLite lokal terpisah.';
        }

        $url = config("database.connections.{$connectionName}.url");
        if (is_string($url) && trim($url) !== '') {
            return 'Dataset publik melarang override DB_URL.';
        }

        if (! $hasBootstrap) {
            return 'Database publik tidak memiliki bukti bootstrap pra-migrasi (scan_dataset_bootstrap); status ambigu ditolak.';
        }

        if ($db->table('scan_dataset_bootstrap')->count() !== 1) {
            return 'Bukti bootstrap dataset publik tidak valid atau ambigu.';
        }

        $bootstrap = $db->table('scan_dataset_bootstrap')->where('id', 1)->first(['mode', 'provenance', 'database_path_hash']);
        if ($bootstrap === null
            || $bootstrap->mode !== 'public'
            || $bootstrap->provenance !== self::PROVENANCE_EXPLICIT_FRESH_PUBLIC
            || ! is_string($bootstrap->database_path_hash)
            || preg_match('/\A[a-f0-9]{64}\z/', $bootstrap->database_path_hash) !== 1) {
            return 'Database tidak memiliki provenance explicit_fresh_public; database lama atau ambigu ditolak untuk mode publik.';
        }

        $actualPath = $this->currentMainSqlitePath($connectionName);
        if ($actualPath === ':memory:') {
            if (! app()->environment('testing')) {
                return 'Database publik in-memory ditolak di luar environment testing.';
            }
            $expectedHash = self::hashCanonicalPath(':memory:');
        } else {
            if ($actualPath === self::defaultFixtureDatabasePath()) {
                return 'Database default fixture (database/database.sqlite) dilarang dipakai sebagai dataset publik.';
            }
            $expectedHash = self::hashCanonicalPath($actualPath);
            if (! hash_equals($bootstrap->database_path_hash, $expectedHash)) {
                return 'Path file SQLite aktif tidak cocok dengan path saat bootstrap publik eksplisit.';
            }
            try {
                $this->privacyGuard->assertPrivateFile($actualPath);
            } catch (DomainException $exception) {
                return $exception->getMessage();
            }

            return null;
        }

        if (! hash_equals($bootstrap->database_path_hash, $expectedHash)) {
            return 'Path file SQLite aktif tidak cocok dengan path saat bootstrap publik eksplisit.';
        }

        return null;
    }

    public function assertPreBootstrappedPublicForMigration(?string $connection = null): void
    {
        $issue = $this->diagnose('public', $connection);
        if ($issue !== null) {
            throw new RuntimeException($issue);
        }
    }

    public function currentMainSqlitePath(?string $connection = null): string
    {
        $db = $this->connection($connection);
        if ($db->getDriverName() !== 'sqlite') {
            throw new RuntimeException('Koneksi aktif bukan SQLite.');
        }

        $rows = $db->select('PRAGMA database_list');
        foreach ($rows as $row) {
            $name = isset($row->name) ? (string) $row->name : '';
            if ($name !== 'main') {
                continue;
            }
            $file = isset($row->file) ? trim((string) $row->file) : '';
            if ($file === '' || $file === ':memory:') {
                return ':memory:';
            }

            return self::canonicalExistingPath($file);
        }

        throw new RuntimeException('Gagal membaca path database utama SQLite.');
    }

    public static function defaultFixtureDatabasePath(): string
    {
        $defaultPath = database_path('database.sqlite');
        $real = realpath($defaultPath);
        if ($real !== false) {
            return self::normalizePathString($real);
        }

        $parent = realpath(dirname($defaultPath));
        if ($parent !== false) {
            return self::normalizePathString($parent.DIRECTORY_SEPARATOR.basename($defaultPath));
        }

        return self::normalizePathString($defaultPath);
    }

    public static function canonicalExistingPath(string $path): string
    {
        $real = realpath($path);
        if ($real === false) {
            throw new RuntimeException('Path file SQLite tidak dapat diselesaikan.');
        }

        return self::normalizePathString($real);
    }

    public static function normalizePathString(string $path): string
    {
        $normalized = str_replace('\\', '/', trim($path));
        $normalized = preg_replace('#/+#', '/', $normalized) ?? $normalized;

        return PHP_OS_FAMILY === 'Windows' ? strtolower($normalized) : $normalized;
    }

    public static function hashCanonicalPath(string $canonicalPath): string
    {
        return hash('sha256', $canonicalPath);
    }

    private function connection(?string $connection): Connection
    {
        return DB::connection($connection);
    }
}
