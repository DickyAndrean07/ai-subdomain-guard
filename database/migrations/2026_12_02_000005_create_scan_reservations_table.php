<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('scan_reservation_guard', function (Blueprint $table): void {
            $table->unsignedBigInteger('id')->primary();
            $table->unsignedBigInteger('version');
        });
        DB::table('scan_reservation_guard')->insert(['id' => 1, 'version' => 0]);
        Schema::create('scan_reservations', function (Blueprint $table): void {
            $table->string('host')->primary();
            $table->uuid('token')->unique();
            $table->unsignedBigInteger('scan_id');
            $table->unsignedBigInteger('expires_at')->index();
            $table->unsignedBigInteger('next_allowed_at');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('scan_reservations');
        Schema::dropIfExists('scan_reservation_guard');
    }
};
