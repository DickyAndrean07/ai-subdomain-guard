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
        $guard = app(DatasetGuard::class);
        $connectionName = DB::connection($this->getConnection())->getName();

        if (! Schema::hasTable('scan_dataset') || DB::table('scan_dataset')->count() !== 1) {
            throw new RuntimeException('Marker scan_dataset tidak valid atau hilang.');
        }

        $datasetMode = DB::table('scan_dataset')->where('id', 1)->value('mode');
        if (! in_array($datasetMode, ['fixture', 'public'], true)) {
            throw new RuntimeException('Nilai mode scan_dataset tidak valid.');
        }

        // Already created by explicit pre-migration bootstrapper: validate invariants without mutating.
        if (Schema::hasTable('scan_dataset_bootstrap')) {
            if (DB::table('scan_dataset_bootstrap')->count() !== 1) {
                throw new RuntimeException('Marker scan_dataset_bootstrap tidak valid.');
            }
            $bootstrapMode = DB::table('scan_dataset_bootstrap')->where('id', 1)->value('mode');
            if ($bootstrapMode !== $datasetMode) {
                throw new RuntimeException('Marker scan_dataset_bootstrap tidak cocok dengan scan_dataset.');
            }

            return;
        }

        Schema::create('scan_dataset_bootstrap', function (Blueprint $table) {
            $table->unsignedTinyInteger('id')->primary();
            $table->string('mode');
            $table->string('provenance');
            $table->string('database_path_hash')->nullable();
            $table->string('initialized_at');
        });

        $initializedAt = gmdate('Y-m-d\TH:i:s\Z');

        if ($datasetMode === 'fixture') {
            $pathHash = DB::connection($connectionName)->getDriverName() === 'sqlite'
                ? DatasetGuard::hashCanonicalPath($guard->currentMainSqlitePath($connectionName))
                : null;

            DB::table('scan_dataset_bootstrap')->insert([
                'id' => 1,
                'mode' => 'fixture',
                'provenance' => DatasetGuard::PROVENANCE_FIXTURE_MIGRATION,
                'database_path_hash' => $pathHash,
                'initialized_at' => $initializedAt,
            ]);
        } else {
            // Historical migration already stamped scan_dataset='public' without pre-migration bootstrap proof.
            // Preserve existing marker and data untouched, but quarantine provenance as ambiguous_existing (fail-closed).
            DB::table('scan_dataset_bootstrap')->insert([
                'id' => 1,
                'mode' => 'public',
                'provenance' => DatasetGuard::PROVENANCE_AMBIGUOUS_EXISTING,
                'database_path_hash' => null,
                'initialized_at' => $initializedAt,
            ]);
        }

        DB::unprepared("CREATE TRIGGER scan_dataset_bootstrap_no_insert BEFORE INSERT ON scan_dataset_bootstrap BEGIN SELECT RAISE(ABORT, 'Dataset bootstrap immutable'); END");
        DB::unprepared("CREATE TRIGGER scan_dataset_bootstrap_no_update BEFORE UPDATE ON scan_dataset_bootstrap BEGIN SELECT RAISE(ABORT, 'Dataset bootstrap immutable'); END");
        DB::unprepared("CREATE TRIGGER scan_dataset_bootstrap_no_delete BEFORE DELETE ON scan_dataset_bootstrap BEGIN SELECT RAISE(ABORT, 'Dataset bootstrap immutable'); END");
    }

    public function down(): void
    {
        Schema::dropIfExists('scan_dataset_bootstrap');
    }
};
