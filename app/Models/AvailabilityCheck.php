<?php

declare(strict_types=1);

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $target_id
 * @property int|null $scan_id
 * @property string|null $unified_run_id
 * @property string $target_path
 * @property string $target_url
 * @property int|null $user_id
 * @property int|null $public_session_id
 * @property string $trigger
 * @property string $status
 * @property string|null $classification
 * @property int|null $http_status
 * @property string|null $redirect_location
 * @property string|null $error_type
 * @property int $attempt_count
 * @property int $max_attempts
 * @property bool $recheck_performed
 * @property bool $reused_from_scan
 * @property bool $threshold_reached
 * @property string|null $in_app_notice
 * @property string|null $reason
 * @property list<array<string, mixed>>|null $attempts_log
 * @property string $checker_version
 * @property CarbonImmutable|null $started_at
 * @property CarbonImmutable|null $finished_at
 */
class AvailabilityCheck extends Model
{
    public const MAX_ATTEMPTS = 2;

    protected $fillable = [
        'target_id',
        'scan_id',
        'unified_run_id',
        'target_path',
        'target_url',
        'user_id',
        'public_session_id',
        'trigger',
        'status',
        'classification',
        'http_status',
        'redirect_location',
        'error_type',
        'attempt_count',
        'max_attempts',
        'recheck_performed',
        'reused_from_scan',
        'threshold_reached',
        'in_app_notice',
        'reason',
        'attempts_log',
        'checker_version',
        'started_at',
        'finished_at',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'recheck_performed' => 'boolean',
            'reused_from_scan' => 'boolean',
            'threshold_reached' => 'boolean',
            'attempts_log' => 'array',
            'started_at' => 'immutable_datetime',
            'finished_at' => 'immutable_datetime',
        ];
    }

    /** @return BelongsTo<Target, $this> */
    public function target(): BelongsTo
    {
        return $this->belongsTo(Target::class);
    }

    /** @return BelongsTo<Scan, $this> */
    public function scan(): BelongsTo
    {
        return $this->belongsTo(Scan::class);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function classificationLabel(): string
    {
        return match ($this->classification) {
            'responding' => 'Merespons',
            'responding_with_error' => 'Merespons tetapi error / akses dibatasi',
            'unreachable_from_probe' => 'Tidak dapat diakses dari titik pemeriksaan',
            'inconclusive' => 'Belum pasti',
            default => 'Menunggu hasil',
        };
    }
}
