<?php

namespace App\Models;

use Database\Factories\FindingOccurrenceFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FindingOccurrence extends Model
{
    /** @use HasFactory<FindingOccurrenceFactory> */
    use HasFactory;

    protected $fillable = [
        'finding_id',
        'scan_id',
        'observation_id',
        'observation_ids',
        'evidence_snippet',
    ];

    protected function casts(): array
    {
        return [
            'observation_ids' => 'array',
        ];
    }

    /** @return BelongsTo<Finding, $this> */
    public function finding(): BelongsTo
    {
        return $this->belongsTo(Finding::class);
    }

    /** @return BelongsTo<Scan, $this> */
    public function scan(): BelongsTo
    {
        return $this->belongsTo(Scan::class);
    }

    /** @return BelongsTo<Observation, $this> */
    public function observation(): BelongsTo
    {
        return $this->belongsTo(Observation::class);
    }
}
