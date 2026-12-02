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
        'error_type',
        'is_truncated',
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
            'is_truncated' => 'boolean',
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
