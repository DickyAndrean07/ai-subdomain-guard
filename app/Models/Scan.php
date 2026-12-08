<?php

namespace App\Models;

use Database\Factories\ScanFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;

/**
 * @property array<string, mixed>|null $configuration
 * @property Carbon|null $started_at
 * @property Carbon|null $finished_at
 */
class Scan extends Model
{
    /** @use HasFactory<ScanFactory> */
    use HasFactory;

    protected $fillable = [
        'target_id',
        'target_path',
        'trigger',
        'user_id',
        'status',
        'started_at',
        'finished_at',
        'checker_version',
        'configuration',
        'failure_reason',
    ];

    protected function casts(): array
    {
        return [
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
            'configuration' => 'array',
        ];
    }

    /** @return BelongsTo<Target, $this> */
    public function target(): BelongsTo
    {
        return $this->belongsTo(Target::class);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return HasMany<Observation, $this> */
    public function observations(): HasMany
    {
        return $this->hasMany(Observation::class);
    }

    /** @return HasOne<Observation, $this> */
    public function regularUserObservation(): HasOne
    {
        return $this->hasOne(Observation::class)->where('identity', 'regular_user');
    }

    /** @return HasOne<Observation, $this> */
    public function botSimulatedObservation(): HasOne
    {
        return $this->hasOne(Observation::class)->where('identity', 'bot_simulated');
    }

    /** @return HasMany<FindingOccurrence, $this> */
    public function occurrences(): HasMany
    {
        return $this->hasMany(FindingOccurrence::class);
    }
}
