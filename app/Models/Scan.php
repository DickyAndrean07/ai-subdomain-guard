<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/** @property array<string, mixed>|null $configuration */
class Scan extends Model
{
    use HasFactory;

    protected $fillable = [
        'target_id',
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

    public function target(): BelongsTo
    {
        return $this->belongsTo(Target::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function observations(): HasMany
    {
        return $this->hasMany(Observation::class);
    }

    public function regularUserObservation(): HasOne
    {
        return $this->hasOne(Observation::class)->where('identity', 'regular_user');
    }

    public function botSimulatedObservation(): HasOne
    {
        return $this->hasOne(Observation::class)->where('identity', 'bot_simulated');
    }

    public function occurrences(): HasMany
    {
        return $this->hasMany(FindingOccurrence::class);
    }
}
