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
        Schema::create('finding_occurrences', function (Blueprint $table) {
            $table->id();
            $table->foreignId('finding_id')->constrained('findings')->cascadeOnDelete();
            $table->foreignId('scan_id')->constrained('scans')->cascadeOnDelete();
            $table->foreignId('observation_id')->nullable()->constrained('observations')->nullOnDelete();
            $table->text('evidence_snippet')->nullable();
            $table->timestamps();

            $table->unique(['finding_id', 'scan_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('finding_occurrences');
    }
};
