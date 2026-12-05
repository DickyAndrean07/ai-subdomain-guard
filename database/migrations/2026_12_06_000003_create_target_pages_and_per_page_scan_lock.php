<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('target_pages', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('target_id')->constrained('targets')->cascadeOnDelete();
            $table->string('path', 255);
            $table->string('label', 255)->nullable();
            $table->timestamps();

            $table->unique(['target_id', 'path']);
        });

        Schema::table('scans', function (Blueprint $table): void {
            $table->string('target_path', 255)->default('/')->after('target_id');
        });

        // Backfill target_path from immutable scan configuration snapshot for any existing non-root scans.
        $scans = DB::table('scans')->select(['id', 'configuration'])->get();
        foreach ($scans as $scan) {
            if (! is_string($scan->configuration) || $scan->configuration === '') {
                continue;
            }
            $decoded = json_decode($scan->configuration, true);
            if (is_array($decoded) && is_string($decoded['target_path'] ?? null) && $decoded['target_path'] !== '' && $decoded['target_path'] !== '/') {
                DB::table('scans')->where('id', $scan->id)->update(['target_path' => $decoded['target_path']]);
            }
        }

        DB::statement('DROP INDEX IF EXISTS scans_one_active_per_target');
        DB::statement("CREATE UNIQUE INDEX scans_one_active_per_target_path ON scans (target_id, target_path) WHERE status IN ('queued', 'running')");
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS scans_one_active_per_target_path');
        DB::statement("CREATE UNIQUE INDEX scans_one_active_per_target ON scans (target_id) WHERE status IN ('queued', 'running')");

        Schema::table('scans', function (Blueprint $table): void {
            $table->dropColumn('target_path');
        });

        Schema::dropIfExists('target_pages');
    }
};
