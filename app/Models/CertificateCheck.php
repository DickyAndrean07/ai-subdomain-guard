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
 * @property string $host_snapshot
 * @property int|null $user_id
 * @property int|null $public_session_id
 * @property string $trigger
 * @property string $status
 * @property string|null $classification
 * @property int $warning_threshold_days
 * @property string|null $pinned_ip
 * @property list<string>|null $resolved_addresses
 * @property CarbonImmutable|null $checked_at
 * @property CarbonImmutable|null $valid_from
 * @property CarbonImmutable|null $valid_to
 * @property int|null $days_remaining
 * @property bool|null $hostname_matches
 * @property bool|null $chain_valid
 * @property string|null $issuer_cn
 * @property string|null $subject_cn
 * @property list<string>|null $san_entries
 * @property string|null $failure_code
 * @property string|null $reason
 * @property string $checker_version
 * @property CarbonImmutable|null $started_at
 * @property CarbonImmutable|null $finished_at
 */
class CertificateCheck extends Model
{
    public const EXPIRING_SOON_THRESHOLD_DAYS = 30;

    protected $fillable = [
        'target_id',
        'scan_id',
        'unified_run_id',
        'host_snapshot',
        'user_id',
        'public_session_id',
        'trigger',
        'status',
        'classification',
        'warning_threshold_days',
        'pinned_ip',
        'resolved_addresses',
        'checked_at',
        'valid_from',
        'valid_to',
        'days_remaining',
        'hostname_matches',
        'chain_valid',
        'issuer_cn',
        'subject_cn',
        'san_entries',
        'failure_code',
        'reason',
        'checker_version',
        'started_at',
        'finished_at',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'resolved_addresses' => 'array',
            'san_entries' => 'array',
            'hostname_matches' => 'boolean',
            'chain_valid' => 'boolean',
            'checked_at' => 'immutable_datetime',
            'valid_from' => 'immutable_datetime',
            'valid_to' => 'immutable_datetime',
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
            'valid' => 'Valid',
            'expiring_soon' => 'Mendekati kedaluwarsa',
            'invalid' => 'Tidak valid',
            'inconclusive' => 'Belum pasti',
            default => 'Menunggu hasil',
        };
    }
}
