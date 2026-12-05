<?php

declare(strict_types=1);

namespace App\Models;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int|null $user_id
 * @property string $actor_identifier
 * @property list<string> $scope_domains
 * @property string $approval_reference
 * @property bool $risk_accepted
 * @property string $risk_acknowledgement_text
 * @property CarbonImmutable $starts_at
 * @property CarbonImmutable $ends_at
 * @property CarbonImmutable|null $revoked_at
 */
class PublicScanSession extends Model
{
    protected $fillable = [
        'user_id',
        'actor_identifier',
        'scope_domains',
        'approval_reference',
        'risk_accepted',
        'risk_acknowledgement_text',
        'starts_at',
        'ends_at',
        'revoked_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'scope_domains' => 'array',
            'risk_accepted' => 'boolean',
            'starts_at' => 'immutable_datetime',
            'ends_at' => 'immutable_datetime',
            'revoked_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function isActiveAt(?CarbonInterface $moment = null): bool
    {
        $now = $moment ?? now()->utc();

        if (! $this->risk_accepted || $this->revoked_at !== null) {
            return false;
        }

        if ($this->starts_at->greaterThanOrEqualTo($this->ends_at)) {
            return false;
        }

        $durationSeconds = $this->ends_at->getTimestamp() - $this->starts_at->getTimestamp();
        if ($durationSeconds <= 0 || $durationSeconds > 7200) {
            return false;
        }

        return $now->greaterThanOrEqualTo($this->starts_at) && $now->lessThan($this->ends_at);
    }

    public static function activeLatest(?CarbonInterface $moment = null): ?self
    {
        $now = ($moment ?? now()->utc())->utc();

        $candidate = self::query()
            ->where('risk_accepted', true)
            ->whereNull('revoked_at')
            ->where('starts_at', '<=', $now)
            ->where('ends_at', '>', $now)
            ->latest('id')
            ->first();

        if (! $candidate instanceof self) {
            return null;
        }

        return $candidate->isActiveAt($now) ? $candidate : null;
    }
}
