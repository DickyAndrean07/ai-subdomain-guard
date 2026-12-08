<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('incident_contacts')) {
            return;
        }

        Schema::create('incident_contacts', function (Blueprint $table): void {
            $table->id();
            $table->string('incident_type', 32)->unique();
            $table->string('division_name', 150);
            $table->string('pic_name', 150)->nullable();
            $table->string('whatsapp_number', 32)->nullable();
            $table->string('updated_by_identifier', 120)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('incident_contacts');
    }
};
