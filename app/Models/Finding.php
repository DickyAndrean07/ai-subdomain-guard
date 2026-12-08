<?php

namespace App\Models;

use Database\Factories\FindingFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $target_id
 * @property string $checker_type
 * @property string $category
 * @property string $fingerprint
 * @property string $severity
 * @property string $review_status
 * @property int $review_version
 * @property Carbon|null $first_seen_at
 * @property Carbon|null $last_seen_at
 * @property string|null $resolution_notes
 */
class Finding extends Model
{
    /** @use HasFactory<FindingFactory> */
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

    /** @return BelongsTo<Target, $this> */
    public function target(): BelongsTo
    {
        return $this->belongsTo(Target::class);
    }

    /** @return HasMany<FindingOccurrence, $this> */
    public function occurrences(): HasMany
    {
        return $this->hasMany(FindingOccurrence::class);
    }

    /** @return HasMany<ReviewEvent, $this> */
    public function reviewEvents(): HasMany
    {
        return $this->hasMany(ReviewEvent::class);
    }

    /** @return HasOne<FindingOccurrence, $this> */
    public function latestOccurrence(): HasOne
    {
        return $this->hasOne(FindingOccurrence::class)->latestOfMany('scan_id');
    }

    /** @return BelongsToMany<Scan, $this> */
    public function scans(): BelongsToMany
    {
        return $this->belongsToMany(Scan::class, 'finding_occurrences');
    }

    /** @param Builder<static> $query
     * @return Builder<static>
     */
    public function scopeNeedsReview(Builder $query): Builder
    {
        return $query->where('review_status', 'needs_review');
    }

    /** @param Builder<static> $query
     * @return Builder<static>
     */
    public function scopeConfirmed(Builder $query): Builder
    {
        return $query->where('review_status', 'confirmed');
    }
}
