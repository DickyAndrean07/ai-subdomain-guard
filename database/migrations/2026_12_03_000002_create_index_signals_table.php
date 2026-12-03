<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('index_signals', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('target_id')->constrained('targets')->restrictOnDelete();
            $table->string('url', 2048);
            $table->string('title', 200)->nullable();
            $table->text('snippet');
            $table->date('seen_in_index_at');
            $table->string('source', 100);
            $table->foreignId('operator_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('operator_identifier', 64);
            $table->string('analysis_status', 32);
            $table->text('analysis_reason');
            $table->string('analysis_rule_version', 64);
            $table->json('signals_detected')->nullable();
            $table->string('dedupe_key', 64)->unique();
            $table->string('review_status', 32)->default('needs_review');
            $table->unsignedInteger('review_version')->default(0);
            $table->timestamps();

            $table->index(['target_id', 'review_status']);
            $table->index(['analysis_status', 'review_status']);
            $table->index(['seen_in_index_at']);
            $table->index(['created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('index_signals');
    }
};
