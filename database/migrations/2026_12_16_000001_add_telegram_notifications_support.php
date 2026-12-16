<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('incident_contacts')) {
            Schema::table('incident_contacts', function (Blueprint $table): void {
                if (! Schema::hasColumn('incident_contacts', 'telegram_chat_id')) {
                    $table->string('telegram_chat_id', 64)->nullable()->after('whatsapp_number');
                }
                if (! Schema::hasColumn('incident_contacts', 'telegram_enabled')) {
                    $table->boolean('telegram_enabled')->default(false)->after('telegram_chat_id');
                }
            });
        }

        if (! Schema::hasTable('telegram_notification_logs')) {
            Schema::create('telegram_notification_logs', function (Blueprint $table): void {
                $table->id();
                $table->string('incident_type', 32);
                $table->string('dedupe_key', 191);
                $table->foreignId('target_id')->nullable()->constrained('targets')->nullOnDelete();
                $table->string('reference_type', 40)->nullable();
                $table->unsignedBigInteger('reference_id')->nullable();
                $table->string('chat_id', 64);
                $table->string('status', 32);
                $table->unsignedSmallInteger('http_status')->nullable();
                $table->string('error_summary', 255)->nullable();
                $table->timestamp('sent_at')->nullable();
                $table->timestamps();

                $table->index(['incident_type', 'dedupe_key', 'status', 'created_at'], 'tg_logs_dedupe_lookup_idx');
                $table->index(['created_at'], 'tg_logs_created_at_idx');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('telegram_notification_logs');

        if (Schema::hasTable('incident_contacts')) {
            Schema::table('incident_contacts', function (Blueprint $table): void {
                $columns = [];
                if (Schema::hasColumn('incident_contacts', 'telegram_enabled')) {
                    $columns[] = 'telegram_enabled';
                }
                if (Schema::hasColumn('incident_contacts', 'telegram_chat_id')) {
                    $columns[] = 'telegram_chat_id';
                }
                if ($columns !== []) {
                    $table->dropColumn($columns);
                }
            });
        }
    }
};
