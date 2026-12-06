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
        Schema::create('availability_checks', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('target_id')->constrained('targets')->cascadeOnDelete();
            $table->string('target_path', 255)->default('/');
            $table->string('target_url', 512);
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedBigInteger('public_session_id')->nullable();
            $table->string('trigger', 20)->default('manual');
            $table->string('status', 20);
            $table->string('classification', 40)->nullable();
            $table->unsignedSmallInteger('http_status')->nullable();
            $table->string('redirect_location', 2048)->nullable();
            $table->string('error_type', 80)->nullable();
            $table->unsignedTinyInteger('attempt_count')->default(0);
            $table->unsignedTinyInteger('max_attempts')->default(2);
            $table->boolean('recheck_performed')->default(false);
            $table->boolean('threshold_reached')->default(false);
            $table->string('in_app_notice', 500)->nullable();
            $table->text('reason')->nullable();
            $table->json('attempts_log')->nullable();
            $table->string('checker_version', 60)->default('availability-checker-1.0.0');
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();

            $table->index(['target_id', 'target_path', 'created_at']);
        });

        DB::statement("CREATE UNIQUE INDEX availability_one_active_per_target_path ON availability_checks (target_id, target_path) WHERE status IN ('queued', 'running')");
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS availability_one_active_per_target_path');
        Schema::dropIfExists('availability_checks');
    }
};
