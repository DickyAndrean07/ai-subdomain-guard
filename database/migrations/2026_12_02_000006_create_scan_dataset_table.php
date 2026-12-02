<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Existing databases are always fixture. Public requires a fresh database.
        $mode = DB::table('targets')->exists() || DB::table('scans')->exists()
            ? 'fixture' : config('scanning.dataset', 'fixture');
        if (! in_array($mode, ['fixture', 'public'], true)) {
            throw new RuntimeException('Dataset tidak valid.');
        }
        Schema::create('scan_dataset', function (Blueprint $table) {
            $table->unsignedTinyInteger('id')->primary();
            $table->string('mode');
        });
        DB::table('scan_dataset')->insert(['id' => 1, 'mode' => $mode]);
        DB::unprepared("CREATE TRIGGER scan_dataset_no_update BEFORE UPDATE ON scan_dataset BEGIN SELECT RAISE(ABORT, 'Dataset immutable'); END");
        DB::unprepared("CREATE TRIGGER scan_dataset_no_delete BEFORE DELETE ON scan_dataset BEGIN SELECT RAISE(ABORT, 'Dataset immutable'); END");
    }

    public function down(): void
    {
        Schema::dropIfExists('scan_dataset');
    }
};
