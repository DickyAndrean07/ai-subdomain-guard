<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('index_signal_review_events', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('index_signal_id')->constrained('index_signals')->cascadeOnDelete();
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('actor_identifier', 64);
            $table->string('from_status', 32);
            $table->string('to_status', 32);
            $table->text('note');
            $table->timestamp('created_at');

            $table->index(['index_signal_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('index_signal_review_events');
    }
};
