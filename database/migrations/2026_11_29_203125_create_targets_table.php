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
        Schema::create('targets', function (Blueprint $table) {
            $table->id();
            $table->string('host')->unique(); // Canonical lowercase host (misal: 'layanan.gresikkab.go.id')
            $table->string('label')->nullable(); // Nama atau deskripsi singkat OPD/layanan
            $table->text('scope_notes')->nullable(); // Catatan persetujuan dan batas scope
            $table->boolean('is_active')->default(true); // Status aktif/arsip
            $table->timestamps();

            $table->index(['is_active', 'host']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('targets');
    }
};
