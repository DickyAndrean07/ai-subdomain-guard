<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('observations', function (Blueprint $table) {
            $table->unsignedInteger('raw_body_bytes')->nullable()->after('is_truncated');
            $table->string('body_sha256', 64)->nullable()->after('raw_body_bytes');
            $table->string('raw_content_type', 191)->nullable()->after('body_sha256');
            $table->string('parse_skip_reason', 64)->nullable()->after('raw_content_type');
            $table->unsignedInteger('analyzed_char_count')->nullable()->after('parse_skip_reason');
            $table->integer('analysis_score')->nullable()->after('analysis_rule_version');
            $table->string('analysis_category', 64)->nullable()->after('analysis_score');
            $table->json('analysis_evidence')->nullable()->after('analysis_category');
            $table->json('response_headers_summary')->nullable()->after('analysis_evidence');
        });

        Schema::table('finding_occurrences', function (Blueprint $table) {
            $table->json('observation_ids')->nullable()->after('observation_id');
        });
    }

    public function down(): void
    {
        Schema::table('finding_occurrences', function (Blueprint $table) {
            $table->dropColumn('observation_ids');
        });

        Schema::table('observations', function (Blueprint $table) {
            $table->dropColumn([
                'raw_body_bytes',
                'body_sha256',
                'raw_content_type',
                'parse_skip_reason',
                'analyzed_char_count',
                'analysis_score',
                'analysis_category',
                'analysis_evidence',
                'response_headers_summary',
            ]);
        });
    }
};
