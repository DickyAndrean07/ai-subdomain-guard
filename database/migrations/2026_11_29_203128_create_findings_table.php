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
        Schema::create('findings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('target_id')->constrained('targets')->restrictOnDelete();
            $table->string('checker_type')->default('judol'); // 'judol', 'content_difference', dll
            $table->string('category')->default('suspicious_content');
            $table->string('fingerprint'); // target + checker + normalized signal hash
            $table->string('severity')->default('medium'); // 'low', 'medium', 'high', 'critical'
            $table->string('review_status')->default('needs_review'); // 'needs_review', 'confirmed', 'dismissed', 'resolved'
            $table->timestamp('first_seen_at');
            $table->timestamp('last_seen_at');
            $table->text('resolution_notes')->nullable();
            $table->timestamps();

            $table->index(['target_id', 'fingerprint']);
            $table->index(['review_status', 'severity']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('findings');
    }
};
