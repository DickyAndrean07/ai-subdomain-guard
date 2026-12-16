<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('attention_mutes')) {
            Schema::create('attention_mutes', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('target_id')->constrained('targets')->cascadeOnDelete();
                $table->string('incident_type', 32);
                $table->string('condition_key', 191);
                $table->string('reason', 255)->nullable();
                $table->string('muted_by_identifier', 100)->nullable();
                $table->timestamps();

                $table->unique(['target_id', 'incident_type', 'condition_key'], 'attention_mutes_unique_condition');
                $table->index(['incident_type', 'created_at'], 'attention_mutes_type_idx');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('attention_mutes');
    }
};
