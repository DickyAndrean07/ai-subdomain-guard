<?php

declare(strict_types=1);

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property string $incident_type
 * @property string $dedupe_key
 * @property int|null $target_id
 * @property string|null $reference_type
 * @property int|null $reference_id
 * @property string $chat_id
 * @property string $status
 * @property int|null $http_status
 * @property string|null $error_summary
 * @property CarbonInterface|null $sent_at
 * @property CarbonInterface|null $created_at
 * @property CarbonInterface|null $updated_at
 */
class TelegramNotificationLog extends Model
{
    public const STATUS_SENT = 'sent';

    public const STATUS_FAILED = 'failed';

    public const STATUS_SKIPPED_COOLDOWN = 'skipped_cooldown';

    protected $fillable = [
        'incident_type',
        'dedupe_key',
        'target_id',
        'reference_type',
        'reference_id',
        'chat_id',
        'status',
        'http_status',
        'error_summary',
        'sent_at',
    ];

    protected function casts(): array
    {
        return [
            'sent_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Target, $this> */
    public function target(): BelongsTo
    {
        return $this->belongsTo(Target::class);
    }
}
