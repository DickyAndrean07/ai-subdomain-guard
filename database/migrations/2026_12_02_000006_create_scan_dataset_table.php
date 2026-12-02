<?php

use App\Scanning\DatasetGuard;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $configured = config('scanning.dataset', 'fixture');
        if (! in_array($configured, ['fixture', 'public'], true)) {
            throw new RuntimeException('Dataset tidak valid.');
        }

        // Pre-bootstrapped public database: verify provenance, path hash, and config match without relabelling.
        if (Schema::hasTable('scan_dataset')) {
            if ($configured !== 'public') {
                throw new RuntimeException('Marker scan_dataset sudah ada dan tidak cocok dengan konfigurasi SCANNING_DATASET.');
            }
            app(DatasetGuard::class)->assertPreBootstrappedPublicForMigration($this->getConnection());

            return;
        }

        // Never infer a fresh public database from empty targets/scans tables.
        // Public dataset MUST be explicitly initialized on a brand-new SQLite file BEFORE migrations.
        if ($configured === 'public') {
            throw new RuntimeException('Dataset public memerlukan database SQLite baru yang diinisialisasi eksplisit sebelum migrasi melalui scan:init-public-database.');
        }

        Schema::create('scan_dataset', function (Blueprint $table) {
            $table->unsignedTinyInteger('id')->primary();
            $table->string('mode');
        });
        DB::table('scan_dataset')->insert(['id' => 1, 'mode' => 'fixture']);
        DB::unprepared("CREATE TRIGGER scan_dataset_no_insert BEFORE INSERT ON scan_dataset BEGIN SELECT RAISE(ABORT, 'Dataset immutable'); END");
        DB::unprepared("CREATE TRIGGER scan_dataset_no_update BEFORE UPDATE ON scan_dataset BEGIN SELECT RAISE(ABORT, 'Dataset immutable'); END");
        DB::unprepared("CREATE TRIGGER scan_dataset_no_delete BEFORE DELETE ON scan_dataset BEGIN SELECT RAISE(ABORT, 'Dataset immutable'); END");
    }

    public function down(): void
    {
        Schema::dropIfExists('scan_dataset');
    }
};
