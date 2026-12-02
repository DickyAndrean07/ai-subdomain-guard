<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('public_request_attempts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('scan_id')->constrained()->restrictOnDelete();
            $table->string('identity');
            $table->string('state');
            $table->string('pinned_ip')->nullable();
            $table->json('resolved_addresses')->nullable();
            $table->timestamp('validated_at')->nullable();
            $table->timestamp('created_at');
            $table->unique(['scan_id', 'identity']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('public_request_attempts');
    }
};
