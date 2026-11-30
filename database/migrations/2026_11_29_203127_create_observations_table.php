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
        Schema::create('observations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('scan_id')->constrained('scans')->cascadeOnDelete();
            $table->string('identity'); // 'regular_user' atau 'bot_simulated'
            $table->string('requested_url');
            $table->timestamp('request_time')->nullable();
            $table->integer('response_status')->nullable();
            $table->integer('duration_ms')->nullable();
            $table->string('final_url')->nullable();
            $table->string('html_title')->nullable();
            $table->text('selected_text_snippet')->nullable();
            $table->json('signals_detected')->nullable();
            $table->string('error_type')->nullable(); // 'timeout', 'dns_failure', 'tls_error', dll
            $table->boolean('is_truncated')->default(false);
            $table->timestamps();

            $table->unique(['scan_id', 'identity']);
            $table->index(['identity', 'response_status']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('observations');
    }
};
