<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('scans', function (Blueprint $table) {
            $table->id();
            $table->foreignId('target_id')->constrained('targets')->restrictOnDelete();
            $table->string('trigger')->default('manual'); // 'manual' atau 'scheduled'
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete(); // Actor operator
            $table->string('status')->default('queued'); // 'queued', 'running', 'completed', 'partial', 'failed', 'cancelled'
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->string('checker_version')->default('1.0.0');
            $table->json('configuration')->nullable();
            $table->text('failure_reason')->nullable();
            $table->timestamps();

            $table->index(['target_id', 'status']);
            $table->index(['status', 'created_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('scans');
    }
};
