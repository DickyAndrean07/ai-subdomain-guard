<?php

declare(strict_types=1);

namespace App\Models;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Schema;

/**
 * @property int $id
 * @property bool $is_enabled
 * @property string $run_time_wib
 * @property CarbonImmutable|null $authorized_until
 * @property bool $unattended_risk_accepted
 * @property string|null $unattended_risk_text
 * @property string|null $approval_reference
 * @property int|null $updated_by_user_id
 * @property string|null $updated_by_identifier
 * @property CarbonImmutable|null $last_evaluated_at
 * @property int $version
 */
class PublicScheduleSetting extends Model
{
    public const SINGLETON_ID = 1;

    public const TRIGGER_WINDOW_MINUTES = 15;

    public $incrementing = false;

    protected $fillable = [
        'id',
        'is_enabled',
        'run_time_wib',
        'authorized_until',
        'unattended_risk_accepted',
        'unattended_risk_text',
        'approval_reference',
        'updated_by_user_id',
        'updated_by_identifier',
        'last_evaluated_at',
        'version',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'is_enabled' => 'boolean',
            'unattended_risk_accepted' => 'boolean',
            'authorized_until' => 'immutable_datetime',
            'last_evaluated_at' => 'immutable_datetime',
            'version' => 'integer',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function updatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by_user_id');
    }

    public static function current(): self
    {
        $existing = self::query()->find(self::SINGLETON_ID);
        if ($existing instanceof self) {
            return $existing;
        }

        return new self([
            'id' => self::SINGLETON_ID,
            'is_enabled' => false,
            'run_time_wib' => '02:00',
            'unattended_risk_accepted' => false,
            'version' => 0,
        ]);
    }

    public static function activeAuthorized(?CarbonInterface $moment = null): ?self
    {
        if (! Schema::hasTable('public_schedule_settings')) {
            return null;
        }

        $setting = self::query()->find(self::SINGLETON_ID);
        if (! $setting instanceof self) {
            return null;
        }

        $nowUtc = ($moment ?? CarbonImmutable::now())->utc();
        if (! $setting->is_enabled
            || ! $setting->unattended_risk_accepted
            || $setting->authorized_until === null
            || $setting->authorized_until->lessThanOrEqualTo($nowUtc)) {
            return null;
        }

        return $setting;
    }

    public function isAuthorizedAt(?CarbonInterface $moment = null): bool
    {
        $nowUtc = ($moment ?? CarbonImmutable::now())->utc();

        return $this->is_enabled
            && $this->unattended_risk_accepted
            && $this->authorized_until !== null
            && $this->authorized_until->greaterThan($nowUtc);
    }

    public function scheduledTimeTodayWib(?CarbonInterface $moment = null): CarbonImmutable
    {
        $nowWib = ($moment ?? CarbonImmutable::now())->toImmutable()->timezone('Asia/Jakarta');
        [$hour, $minute] = $this->parsedHourMinute();

        return $nowWib->setTime($hour, $minute, 0);
    }

    public function nextRunAtWib(?CarbonInterface $moment = null, bool $alreadyRecordedToday = false): ?CarbonImmutable
    {
        $nowWib = ($moment ?? CarbonImmutable::now())->toImmutable()->timezone('Asia/Jakarta');
        if (! $this->isAuthorizedAt($nowWib)) {
            return null;
        }

        $todaySlot = $this->scheduledTimeTodayWib($nowWib);
        $windowEnd = $todaySlot->addMinutes(self::TRIGGER_WINDOW_MINUTES);

        $candidate = (! $alreadyRecordedToday && $nowWib->lessThan($windowEnd))
            ? $todaySlot
            : $todaySlot->addDay();

        if ($this->authorized_until !== null && $candidate->utc()->greaterThan($this->authorized_until)) {
            return null;
        }

        return $candidate;
    }

    /** @return array{0: int, 1: int} */
    private function parsedHourMinute(): array
    {
        if (preg_match('/\A([01]\d|2[0-3]):([0-5]\d)\z/', $this->run_time_wib, $matches) === 1) {
            return [(int) $matches[1], (int) $matches[2]];
        }

        return [2, 0];
    }
}
