<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('observations', function (Blueprint $table): void {
            $table->string('analysis_status')->nullable()->after('signals_detected');
            $table->text('analysis_reason')->nullable()->after('analysis_status');
            $table->string('analysis_rule_version')->nullable()->after('analysis_reason');
            $table->index(['analysis_status', 'analysis_rule_version']);
        });
    }

    public function down(): void
    {
        Schema::table('observations', function (Blueprint $table): void {
            $table->dropIndex(['analysis_status', 'analysis_rule_version']);
            $table->dropColumn(['analysis_status', 'analysis_reason', 'analysis_rule_version']);
        });
    }
};
