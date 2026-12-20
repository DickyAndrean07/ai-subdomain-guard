<?php

namespace App\Models;

use Database\Factories\ObservationFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Observation extends Model
{
    /** @use HasFactory<ObservationFactory> */
    use HasFactory;

    protected $fillable = [
        'scan_id',
        'identity',
        'requested_url',
        'user_agent',
        'redirect_location',
        'request_time',
        'response_status',
        'duration_ms',
        'final_url',
        'html_title',
        'selected_text_snippet',
        'signals_detected',
        'analysis_status',
        'analysis_reason',
        'analysis_rule_version',
        'analysis_score',
        'analysis_category',
        'analysis_evidence',
        'error_type',
        'is_truncated',
        'raw_body_bytes',
        'body_sha256',
        'raw_content_type',
        'parse_skip_reason',
        'analyzed_char_count',
        'response_headers_summary',
    ];

    protected function casts(): array
    {
        return [
            'request_time' => 'datetime',
            'response_status' => 'integer',
            'duration_ms' => 'integer',
            'signals_detected' => 'array',
            'analysis_status' => 'string',
            'analysis_rule_version' => 'string',
            'analysis_score' => 'integer',
            'analysis_category' => 'string',
            'analysis_evidence' => 'array',
            'is_truncated' => 'boolean',
            'raw_body_bytes' => 'integer',
            'analyzed_char_count' => 'integer',
            'response_headers_summary' => 'array',
        ];
    }

    /** @return BelongsTo<Scan, $this> */
    public function scan(): BelongsTo
    {
        return $this->belongsTo(Scan::class);
    }

    /** @return HasMany<FindingOccurrence, $this> */
    public function occurrences(): HasMany
    {
        return $this->hasMany(FindingOccurrence::class);
    }
}
