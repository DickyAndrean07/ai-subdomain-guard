<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('public_schedule_settings', function (Blueprint $table): void {
            $table->unsignedTinyInteger('id')->primary();
            $table->boolean('is_enabled')->default(false);
            $table->string('run_time_wib', 5)->default('02:00');
            $table->timestamp('authorized_until')->nullable();
            $table->boolean('unattended_risk_accepted')->default(false);
            $table->text('unattended_risk_text')->nullable();
            $table->string('approval_reference', 255)->nullable();
            $table->foreignId('updated_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('updated_by_identifier', 120)->nullable();
            $table->timestamp('last_evaluated_at')->nullable();
            $table->unsignedInteger('version')->default(0);
            $table->timestamps();
        });

        Schema::create('public_schedule_runs', function (Blueprint $table): void {
            $table->id();
            $table->string('scheduled_date_wib', 10)->unique();
            $table->string('scheduled_time_wib', 5);
            $table->string('status', 24);
            $table->text('skip_reason')->nullable();
            $table->string('unified_run_id', 64)->nullable()->index();
            $table->unsignedInteger('target_count')->default(0);
            $table->unsignedInteger('page_count')->default(0);
            $table->unsignedInteger('worst_case_http_requests')->default(0);
            $table->unsignedInteger('worst_case_tls_checks')->default(0);
            $table->unsignedInteger('queued_scans_count')->default(0);
            $table->unsignedInteger('completed_scans_count')->default(0);
            $table->unsignedInteger('failed_scans_count')->default(0);
            $table->timestamp('triggered_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('public_schedule_runs');
        Schema::dropIfExists('public_schedule_settings');
    }
};
