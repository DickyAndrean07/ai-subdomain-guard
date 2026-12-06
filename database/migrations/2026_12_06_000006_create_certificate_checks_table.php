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
        Schema::create('certificate_checks', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('target_id')->constrained('targets')->cascadeOnDelete();
            $table->string('host_snapshot', 253);
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedBigInteger('public_session_id')->nullable();
            $table->string('trigger', 20)->default('manual');
            $table->string('status', 20);
            $table->string('classification', 40)->nullable();
            $table->unsignedSmallInteger('warning_threshold_days')->default(30);
            $table->string('pinned_ip', 64)->nullable();
            $table->json('resolved_addresses')->nullable();
            $table->timestamp('checked_at')->nullable();
            $table->timestamp('valid_from')->nullable();
            $table->timestamp('valid_to')->nullable();
            $table->integer('days_remaining')->nullable();
            $table->boolean('hostname_matches')->nullable();
            $table->boolean('chain_valid')->nullable();
            $table->string('issuer_cn', 255)->nullable();
            $table->string('subject_cn', 255)->nullable();
            $table->json('san_entries')->nullable();
            $table->string('failure_code', 80)->nullable();
            $table->text('reason')->nullable();
            $table->string('checker_version', 60)->default('certificate-checker-1.0.0');
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();

            $table->index(['target_id', 'created_at']);
        });

        DB::statement("CREATE UNIQUE INDEX certificate_one_active_per_target ON certificate_checks (target_id) WHERE status IN ('queued', 'running')");
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS certificate_one_active_per_target');
        Schema::dropIfExists('certificate_checks');
    }
};
