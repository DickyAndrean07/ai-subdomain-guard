<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement('DROP INDEX IF EXISTS availability_one_active_per_target_path');
        DB::statement('DROP INDEX IF EXISTS certificate_one_active_per_target');

        Schema::table('availability_checks', function (Blueprint $table): void {
            $table->foreignId('scan_id')->nullable()->after('target_id')->constrained('scans')->nullOnDelete();
            $table->string('unified_run_id', 64)->nullable()->after('scan_id')->index();
            $table->boolean('reused_from_scan')->default(false)->after('recheck_performed');
        });

        Schema::table('certificate_checks', function (Blueprint $table): void {
            $table->foreignId('scan_id')->nullable()->after('target_id')->constrained('scans')->nullOnDelete();
            $table->string('unified_run_id', 64)->nullable()->after('scan_id')->index();
        });

        // Recreate SQLite partial unique indexes after table rebuild so completed history rows never collide.
        DB::statement("CREATE UNIQUE INDEX availability_one_active_per_target_path ON availability_checks (target_id, target_path) WHERE status IN ('queued', 'running')");
        DB::statement("CREATE UNIQUE INDEX certificate_one_active_per_target ON certificate_checks (target_id) WHERE status IN ('queued', 'running')");
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS availability_one_active_per_target_path');
        DB::statement('DROP INDEX IF EXISTS certificate_one_active_per_target');

        Schema::table('certificate_checks', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('scan_id');
            $table->dropIndex(['unified_run_id']);
            $table->dropColumn('unified_run_id');
        });

        Schema::table('availability_checks', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('scan_id');
            $table->dropIndex(['unified_run_id']);
            $table->dropColumn(['unified_run_id', 'reused_from_scan']);
        });

        DB::statement("CREATE UNIQUE INDEX availability_one_active_per_target_path ON availability_checks (target_id, target_path) WHERE status IN ('queued', 'running')");
        DB::statement("CREATE UNIQUE INDEX certificate_one_active_per_target ON certificate_checks (target_id) WHERE status IN ('queued', 'running')");
    }
};
