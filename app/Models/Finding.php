<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Finding extends Model
{
    use HasFactory;

    protected $fillable = [
        'target_id',
        'checker_type',
        'category',
        'fingerprint',
        'severity',
        'review_status',
        'review_version',
        'first_seen_at',
        'last_seen_at',
        'resolution_notes',
    ];

    protected function casts(): array
    {
        return [
            'first_seen_at' => 'datetime',
            'last_seen_at' => 'datetime',
            'review_version' => 'integer',
        ];
    }

    public function target(): BelongsTo
    {
        return $this->belongsTo(Target::class);
    }

    public function occurrences(): HasMany
    {
        return $this->hasMany(FindingOccurrence::class);
    }

    /** @return HasMany<ReviewEvent, $this> */
    public function reviewEvents(): HasMany
    {
        return $this->hasMany(ReviewEvent::class);
    }

    public function latestOccurrence(): HasOne
    {
        return $this->hasOne(FindingOccurrence::class)->latestOfMany('scan_id');
    }

    public function scans(): BelongsToMany
    {
        return $this->belongsToMany(Scan::class, 'finding_occurrences');
    }

    public function scopeNeedsReview(Builder $query): Builder
    {
        return $query->where('review_status', 'needs_review');
    }

    public function scopeConfirmed(Builder $query): Builder
    {
        return $query->where('review_status', 'confirmed');
    }
}
