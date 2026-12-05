<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('public_scan_sessions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('actor_identifier', 64);
            $table->json('scope_domains');
            $table->string('approval_reference', 500);
            $table->boolean('risk_accepted')->default(false);
            $table->text('risk_acknowledgement_text');
            $table->timestamp('starts_at');
            $table->timestamp('ends_at');
            $table->timestamp('revoked_at')->nullable();
            $table->timestamps();

            $table->index(['ends_at', 'revoked_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('public_scan_sessions');
    }
};
