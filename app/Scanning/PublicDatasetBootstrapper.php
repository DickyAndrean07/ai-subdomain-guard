<?php

declare(strict_types=1);

namespace App\Scanning;

use Closure;
use DomainException;
use Illuminate\Support\Facades\DB;
use PDO;
use Throwable;

final class PublicDatasetBootstrapper
{
    private PrivatePathGuard $privacyGuard;

    /** @var Closure(string): PDO */
    private Closure $openPdo;

    /**
     * @param  (Closure(string): PDO)|null  $openPdo
     */
    public function __construct(
        ?PrivatePathGuard $privacyGuard = null,
        ?Closure $openPdo = null,
    ) {
        $this->privacyGuard = $privacyGuard ?? new PrivatePathGuard;
        $this->openPdo = $openPdo ?? static fn (string $filePath): PDO => new PDO('sqlite:'.$filePath, null, null, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        ]);
    }

    /**
     * Explicitly bootstrap a brand-new SQLite file for the public dataset BEFORE any Laravel migrations run.
     *
     * @return array{path: string, path_hash: string, initialized_at: string}
     */
    public function initializePublicFile(string $path): array
    {
        $trimmed = trim($path);
        if ($trimmed === '' || $trimmed === ':memory:' || str_contains($trimmed, "\0")) {
            throw new DomainException('Path database SQLite publik harus berupa file baru yang eksplisit.');
        }

        if (str_starts_with($trimmed, '\\\\') || str_starts_with($trimmed, '//')) {
            throw new DomainException('Path jaringan/UNC dilarang untuk database publik.');
        }

        $filename = basename($trimmed);
        if ($filename === '' || $filename === '.' || $filename === '..' || ! str_ends_with(strtolower($filename), '.sqlite')) {
            throw new DomainException('Nama file database publik harus berakhiran .sqlite.');
        }

        $parentDir = dirname($trimmed);
        $realParent = realpath($parentDir);
        if ($realParent === false || ! is_dir($realParent) || ! is_writable($realParent)) {
            throw new DomainException('Direktori tujuan database publik tidak ditemukan atau tidak dapat ditulis.');
        }

        // Enforce private directory location & ACL BEFORE creating any file on disk.
        $this->privacyGuard->assertPrivateParentDirectory($parentDir);

        $targetPath = $realParent.DIRECTORY_SEPARATOR.$filename;
        $canonicalTarget = DatasetGuard::normalizePathString($targetPath);

        if ($canonicalTarget === DatasetGuard::defaultFixtureDatabasePath()) {
            throw new DomainException('Path default database/database.sqlite dilarang diinisialisasi sebagai dataset publik.');
        }

        if (file_exists($targetPath) || is_link($targetPath)) {
            throw new DomainException('File database sudah ada. Dataset publik wajib menggunakan file SQLite baru sebelum migrasi.');
        }

        // Atomic exclusive file creation (O_CREAT | O_EXCL) prevents overwriting an existing file at creation time.
        $handle = @fopen($targetPath, 'xb');
        if ($handle === false) {
            throw new DomainException('Gagal membuat file SQLite baru secara eksklusif; pastikan path belum ada.');
        }
        fclose($handle);

        $pdo = null;
        try {
            clearstatcache(true, $targetPath);

            // Re-verify effective file + parent ACL (including symlink check) before initializing schema.
            $this->privacyGuard->assertPrivateFile($targetPath);

            $canonicalExisting = DatasetGuard::canonicalExistingPath($targetPath);
            $pathHash = DatasetGuard::hashCanonicalPath($canonicalExisting);
            $initializedAt = gmdate('Y-m-d\TH:i:s\Z');

            $pdo = ($this->openPdo)($targetPath);
            $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
            $pdo->exec('PRAGMA foreign_keys = ON');

            $countStmt = $pdo->query("SELECT count(*) FROM sqlite_master WHERE name NOT LIKE 'sqlite_%'");
            if ($countStmt === false || (int) $countStmt->fetchColumn() !== 0) {
                throw new DomainException('Database SQLite target tidak kosong sebelum bootstrap publik.');
            }

            $pdo->beginTransaction();
            try {
                $this->installPublicBootstrapSchema($pdo, $pathHash, $initializedAt);
                $pdo->commit();
            } catch (Throwable $exception) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                throw $exception;
            }

            $pdo = null;

            return [
                'path' => $canonicalExisting,
                'path_hash' => $pathHash,
                'initialized_at' => $initializedAt,
            ];
        } catch (Throwable $exception) {
            $pdo = null;

            // Fail-closed WITHOUT automatic unlink(): cannot prove file identity was not swapped between fopen and PDO.
            throw new DomainException(
                'Gagal menginisialisasi database publik baru: '.$exception->getMessage()
                .' Tidak ada file yang dihapus otomatis; periksa artefak secara manual di: '.$targetPath,
                previous: $exception,
            );
        }
    }

    /**
     * Explicitly bootstrap a brand-new in-memory SQLite database strictly in the testing environment BEFORE migrations.
     */
    public function initializeInMemoryForTesting(?string $connection = null): void
    {
        if (! app()->environment('testing')) {
            throw new DomainException('Bootstrap publik in-memory hanya diizinkan pada environment testing.');
        }

        $db = DB::connection($connection);
        $guard = new DatasetGuard;
        if ($guard->currentMainSqlitePath($db->getName()) !== ':memory:') {
            throw new DomainException('Koneksi testing harus menggunakan SQLite :memory:.');
        }

        $pdo = $db->getPdo();
        $countStmt = $pdo->query("SELECT count(*) FROM sqlite_master WHERE name NOT LIKE 'sqlite_%'");
        if ($countStmt === false || (int) $countStmt->fetchColumn() !== 0) {
            throw new DomainException('Database in-memory testing harus kosong (nol tabel) sebelum bootstrap publik.');
        }

        $pathHash = DatasetGuard::hashCanonicalPath(':memory:');
        $initializedAt = gmdate('Y-m-d\TH:i:s\Z');

        $pdo->beginTransaction();
        try {
            $this->installPublicBootstrapSchema($pdo, $pathHash, $initializedAt);
            $pdo->commit();
        } catch (Throwable $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $exception;
        }
    }

    private function installPublicBootstrapSchema(PDO $pdo, string $pathHash, string $initializedAt): void
    {
        $pdo->exec(<<<'SQL'
            CREATE TABLE scan_dataset (
                id INTEGER PRIMARY KEY NOT NULL CHECK (id = 1),
                mode VARCHAR NOT NULL CHECK (mode IN ('fixture', 'public'))
            )
        SQL);
        $stmtDataset = $pdo->prepare('INSERT INTO scan_dataset (id, mode) VALUES (1, :mode)');
        $stmtDataset->execute([':mode' => 'public']);
        $pdo->exec("CREATE TRIGGER scan_dataset_no_insert BEFORE INSERT ON scan_dataset BEGIN SELECT RAISE(ABORT, 'Dataset immutable'); END");
        $pdo->exec("CREATE TRIGGER scan_dataset_no_update BEFORE UPDATE ON scan_dataset BEGIN SELECT RAISE(ABORT, 'Dataset immutable'); END");
        $pdo->exec("CREATE TRIGGER scan_dataset_no_delete BEFORE DELETE ON scan_dataset BEGIN SELECT RAISE(ABORT, 'Dataset immutable'); END");

        $pdo->exec(<<<'SQL'
            CREATE TABLE scan_dataset_bootstrap (
                id INTEGER PRIMARY KEY NOT NULL CHECK (id = 1),
                mode VARCHAR NOT NULL CHECK (mode IN ('fixture', 'public')),
                provenance VARCHAR NOT NULL CHECK (provenance IN ('explicit_fresh_public', 'fixture_migration', 'ambiguous_existing')),
                database_path_hash VARCHAR NULL,
                initialized_at VARCHAR NOT NULL
            )
        SQL);
        $stmtBootstrap = $pdo->prepare(
            'INSERT INTO scan_dataset_bootstrap (id, mode, provenance, database_path_hash, initialized_at) VALUES (1, :mode, :provenance, :hash, :initialized_at)'
        );
        $stmtBootstrap->execute([
            ':mode' => 'public',
            ':provenance' => DatasetGuard::PROVENANCE_EXPLICIT_FRESH_PUBLIC,
            ':hash' => $pathHash,
            ':initialized_at' => $initializedAt,
        ]);
        $pdo->exec("CREATE TRIGGER scan_dataset_bootstrap_no_insert BEFORE INSERT ON scan_dataset_bootstrap BEGIN SELECT RAISE(ABORT, 'Dataset bootstrap immutable'); END");
        $pdo->exec("CREATE TRIGGER scan_dataset_bootstrap_no_update BEFORE UPDATE ON scan_dataset_bootstrap BEGIN SELECT RAISE(ABORT, 'Dataset bootstrap immutable'); END");
        $pdo->exec("CREATE TRIGGER scan_dataset_bootstrap_no_delete BEFORE DELETE ON scan_dataset_bootstrap BEGIN SELECT RAISE(ABORT, 'Dataset bootstrap immutable'); END");
    }
}
