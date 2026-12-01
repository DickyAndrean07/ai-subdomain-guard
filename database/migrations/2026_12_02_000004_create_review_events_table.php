<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('review_events', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('finding_id')->constrained('findings')->restrictOnDelete();
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('actor_identifier');
            $table->string('from_status');
            $table->string('to_status');
            $table->text('note');
            $table->timestamp('created_at');

            $table->index(['finding_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('review_events');
    }
};
