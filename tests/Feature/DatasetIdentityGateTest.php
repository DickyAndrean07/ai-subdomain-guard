<?php

use App\Models\Scan;
use App\Models\Target;
use App\Models\User;
use App\Scanning\DatasetGuard;
use App\Scanning\PublicDatasetBootstrapper;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;

function makeTempSqlitePath(string $prefix): string
{
    $dir = sys_get_temp_dir().DIRECTORY_SEPARATOR.'guard-dataset-'.bin2hex(random_bytes(6));
    mkdir($dir, 0777, true);

    return $dir.DIRECTORY_SEPARATOR.$prefix.'.sqlite';
}

function cleanupTempSqlitePath(string $path): void
{
    foreach ([$path, $path.'-wal', $path.'-shm', $path.'-journal'] as $file) {
        if (is_file($file)) {
            @unlink($file);
        }
    }
    $dir = dirname($path);
    if (is_dir($dir) && str_starts_with(basename($dir), 'guard-dataset-')) {
        @rmdir($dir);
    }
}

/**
 * @template T
 *
 * @param  Closure(string): T  $callback
 * @return T
 */
function withIsolatedSqliteConnection(string $path, Closure $callback): mixed
{
    $originalDefault = DB::getDefaultConnection();
    $originalDataset = config('scanning.dataset');
    $connectionName = 'dataset_gate_file';

    config()->set("database.connections.{$connectionName}", [
        'driver' => 'sqlite',
        'url' => '',
        'database' => $path,
        'prefix' => '',
        'foreign_key_constraints' => true,
        'busy_timeout' => 5000,
    ]);
    DB::purge($connectionName);
    DB::setDefaultConnection($connectionName);

    try {
        return $callback($path);
    } finally {
        DB::disconnect($connectionName);
        DB::setDefaultConnection($originalDefault);
        DB::purge($connectionName);
        config()->set('scanning.dataset', $originalDataset);
    }
}

function runLegacyMigrationsBeforeDataset(string $path): void
{
    touch($path);
    withIsolatedSqliteConnection($path, function (): void {
        config()->set('scanning.dataset', 'fixture');
        $files = glob(database_path('migrations/*.php')) ?: [];
        sort($files);
        foreach ($files as $file) {
            $name = basename($file, '.php');
            if ($name >= '2026_12_02_000006_create_scan_dataset_table') {
                continue;
            }
            Artisan::call('migrate', [
                '--database' => 'dataset_gate_file',
                '--path' => 'database/migrations/'.$name.'.php',
                '--force' => true,
                '--no-interaction' => true,
            ]);
        }
    });
}

test('empty legacy database with migration history and users cannot be labelled public on migrate', function () {
    $path = makeTempSqlitePath('legacy-empty');

    try {
        runLegacyMigrationsBeforeDataset($path);

        withIsolatedSqliteConnection($path, function (): void {
            User::factory()->create(['email' => 'operator.legacy@local.test']);
            expect(Target::count())->toBe(0)
                ->and(Scan::count())->toBe(0)
                ->and(User::count())->toBe(1)
                ->and(DB::table('migrations')->count())->toBeGreaterThan(0);

            config()->set('scanning.dataset', 'public');

            expect(fn () => Artisan::call('migrate', [
                '--database' => 'dataset_gate_file',
                '--force' => true,
                '--no-interaction' => true,
            ]))->toThrow(RuntimeException::class);

            expect(fn () => app(DatasetGuard::class)->assertMode('public'))
                ->toThrow(DomainException::class);
            expect(User::count())->toBe(1);
        });
    } finally {
        cleanupTempSqlitePath($path);
    }
});

test('legacy database containing targets or scans cannot be labelled public and remains fixture when migrated normally', function () {
    $path = makeTempSqlitePath('legacy-populated');

    try {
        runLegacyMigrationsBeforeDataset($path);

        withIsolatedSqliteConnection($path, function (): void {
            $target = Target::factory()->create(['host' => 'lama.fixture.test']);
            Scan::factory()->create(['target_id' => $target->id]);

            config()->set('scanning.dataset', 'public');
            expect(fn () => Artisan::call('migrate', [
                '--database' => 'dataset_gate_file',
                '--force' => true,
                '--no-interaction' => true,
            ]))->toThrow(RuntimeException::class);

            config()->set('scanning.dataset', 'fixture');
            expect(Artisan::call('migrate', [
                '--database' => 'dataset_gate_file',
                '--force' => true,
                '--no-interaction' => true,
            ]))->toBe(0);

            app(DatasetGuard::class)->assertMode('fixture');
            expect(DB::table('scan_dataset')->where('id', 1)->value('mode'))->toBe('fixture')
                ->and(DB::table('scan_dataset_bootstrap')->where('id', 1)->value('provenance'))->toBe('fixture_migration')
                ->and(Target::count())->toBe(1)
                ->and(Scan::count())->toBe(1);

            config()->set('scanning.dataset', 'public');
            expect(fn () => app(DatasetGuard::class)->assertMode('public'))
                ->toThrow(DomainException::class);
        });
    } finally {
        cleanupTempSqlitePath($path);
    }
});

test('previously migrated database stamped public without explicit bootstrap is rejected before and after additive migration without mutating data', function () {
    $path = makeTempSqlitePath('already-migrated-buggy-public');

    try {
        runLegacyMigrationsBeforeDataset($path);

        withIsolatedSqliteConnection($path, function (): void {
            User::factory()->create(['email' => 'legacy.operator@local.test']);

            // Simulate the historical bug: 2026_12_02_000006 already ran on an empty legacy DB and stamped mode='public'.
            DB::statement('CREATE TABLE scan_dataset (id integer primary key not null, mode varchar not null)');
            DB::table('scan_dataset')->insert(['id' => 1, 'mode' => 'public']);
            DB::unprepared("CREATE TRIGGER scan_dataset_no_update BEFORE UPDATE ON scan_dataset BEGIN SELECT RAISE(ABORT, 'Dataset immutable'); END");
            DB::unprepared("CREATE TRIGGER scan_dataset_no_delete BEFORE DELETE ON scan_dataset BEGIN SELECT RAISE(ABORT, 'Dataset immutable'); END");
            DB::table('migrations')->insert([
                'migration' => '2026_12_02_000006_create_scan_dataset_table',
                'batch' => 99,
            ]);

            config()->set('scanning.dataset', 'public');

            // Even BEFORE the new additive migration runs, DatasetGuard must fail-closed on public.
            expect(fn () => app(DatasetGuard::class)->assertMode('public'))
                ->toThrow(DomainException::class);

            // Running pending migrations (including the new additive bootstrap migration) must NOT silently mutate scan_dataset or users.
            expect(Artisan::call('migrate', [
                '--database' => 'dataset_gate_file',
                '--force' => true,
                '--no-interaction' => true,
            ]))->toBe(0);

            expect(DB::table('scan_dataset')->where('id', 1)->value('mode'))->toBe('public')
                ->and(DB::table('scan_dataset_bootstrap')->where('id', 1)->value('mode'))->toBe('public')
                ->and(DB::table('scan_dataset_bootstrap')->where('id', 1)->value('provenance'))->toBe('ambiguous_existing')
                ->and(DB::table('scan_dataset_bootstrap')->where('id', 1)->value('database_path_hash'))->toBeNull()
                ->and(User::count())->toBe(1);

            // Both public and fixture modes must fail-closed on this quarantined ambiguous database.
            expect(fn () => app(DatasetGuard::class)->assertMode('public'))
                ->toThrow(DomainException::class);

            config()->set('scanning.dataset', 'fixture');
            expect(fn () => app(DatasetGuard::class)->assertMode('fixture'))
                ->toThrow(DomainException::class);
        });
    } finally {
        cleanupTempSqlitePath($path);
    }
});

test('brand new public sqlite database explicitly bootstrapped before migration passes public dataset guard and blocks mutation', function () {
    $path = makeTempSqlitePath('fresh-public');
    $copiedPath = makeTempSqlitePath('copied-public');

    try {
        $this->artisan('scan:init-public-database', ['path' => $path])->assertSuccessful();
        expect(is_file($path))->toBeTrue();

        withIsolatedSqliteConnection($path, function () use ($path, $copiedPath): void {
            // Mismatched config during migrate must fail-closed.
            config()->set('scanning.dataset', 'fixture');
            expect(fn () => Artisan::call('migrate', [
                '--database' => 'dataset_gate_file',
                '--path' => 'database/migrations/2026_12_02_000006_create_scan_dataset_table.php',
                '--force' => true,
                '--no-interaction' => true,
            ]))->toThrow(RuntimeException::class);

            // Matching public config completes full migrations cleanly.
            config()->set('scanning.dataset', 'public');
            expect(Artisan::call('migrate', [
                '--database' => 'dataset_gate_file',
                '--force' => true,
                '--no-interaction' => true,
            ]))->toBe(0);

            app(DatasetGuard::class)->assertMode('public');

            expect(DB::table('scan_dataset')->where('id', 1)->value('mode'))->toBe('public')
                ->and(DB::table('scan_dataset_bootstrap')->where('id', 1)->value('provenance'))->toBe('explicit_fresh_public')
                ->and(fn () => DB::table('scan_dataset_bootstrap')->update(['provenance' => 'fixture_migration']))->toThrow(QueryException::class)
                ->and(fn () => DB::table('scan_dataset_bootstrap')->delete())->toThrow(QueryException::class);

            config()->set('scanning.dataset', 'fixture');
            expect(fn () => app(DatasetGuard::class)->assertMode('fixture'))
                ->toThrow(DomainException::class);

            // Copying the bootstrapped public DB to a different path must fail path verification.
            copy($path, $copiedPath);
        });

        withIsolatedSqliteConnection($copiedPath, function (): void {
            config()->set('scanning.dataset', 'public');
            expect(fn () => app(DatasetGuard::class)->assertMode('public'))
                ->toThrow(DomainException::class);
        });
    } finally {
        cleanupTempSqlitePath($path);
        cleanupTempSqlitePath($copiedPath);
    }
});

test('public bootstrapper rejects existing files, default database path, and non-sqlite paths before opening', function () {
    $existingPath = makeTempSqlitePath('already-exists');
    touch($existingPath);

    try {
        expect(fn () => app(PublicDatasetBootstrapper::class)->initializePublicFile($existingPath))
            ->toThrow(DomainException::class);

        expect(fn () => app(PublicDatasetBootstrapper::class)->initializePublicFile(database_path('database.sqlite')))
            ->toThrow(DomainException::class);

        expect(fn () => app(PublicDatasetBootstrapper::class)->initializePublicFile(':memory:'))
            ->toThrow(DomainException::class);

        $this->artisan('scan:init-public-database', ['path' => $existingPath])->assertFailed();
    } finally {
        cleanupTempSqlitePath($existingPath);
    }
});

test('public init command refuses DB_URL override and preflight reports exact dataset issue offline', function () {
    $path = makeTempSqlitePath('preflight-check');

    try {
        config()->set('database.connections.sqlite.url', 'sqlite:///override.sqlite');
        $this->artisan('scan:init-public-database', ['path' => $path])->assertFailed();
        expect(file_exists($path))->toBeFalse();

        config()->set('database.connections.sqlite.url', '');
        $this->artisan('scan:init-public-database', ['path' => $path])->assertSuccessful();
        // Second init on the same path must fail-closed (no overwrite).
        $this->artisan('scan:init-public-database', ['path' => $path])->assertFailed();

        withIsolatedSqliteConnection($path, function (): void {
            config()->set('scanning.dataset', 'public');
            expect(Artisan::call('migrate', [
                '--database' => 'dataset_gate_file',
                '--force' => true,
                '--no-interaction' => true,
            ]))->toBe(0);

            // Dataset gate itself is satisfied; public preflight still fails because enabled/transport_verified/O-02 remain closed.
            expect(app(DatasetGuard::class)->diagnose('public'))->toBeNull();
            $this->artisan('scan:public-preflight')
                ->assertFailed()
                ->expectsOutputToContain('Eksekusi publik dinonaktifkan.')
                ->doesntExpectOutputToContain('Database publik terpisah belum siap');
        });
    } finally {
        cleanupTempSqlitePath($path);
    }
});
