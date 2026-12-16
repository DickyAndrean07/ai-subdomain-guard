<?php

declare(strict_types=1);

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Schema;

/**
 * @property int $id
 * @property int $target_id
 * @property string $incident_type
 * @property string $condition_key
 * @property string|null $reason
 * @property string|null $muted_by_identifier
 * @property CarbonInterface|null $created_at
 * @property CarbonInterface|null $updated_at
 */
class AttentionMute extends Model
{
    protected $fillable = [
        'target_id',
        'incident_type',
        'condition_key',
        'reason',
        'muted_by_identifier',
    ];

    /** @return BelongsTo<Target, $this> */
    public function target(): BelongsTo
    {
        return $this->belongsTo(Target::class);
    }

    public static function isTableReady(): bool
    {
        return Schema::hasTable('attention_mutes');
    }

    public static function isMuted(int $targetId, string $incidentType, string $conditionKey): bool
    {
        if (! self::isTableReady()) {
            return false;
        }

        return self::query()
            ->where('target_id', $targetId)
            ->where('incident_type', $incidentType)
            ->where('condition_key', $conditionKey)
            ->exists();
    }

    /**
     * @return array<string, bool> Map keyed by "{$targetId}|{$incidentType}|{$conditionKey}"
     */
    public static function activeLookupMap(): array
    {
        if (! self::isTableReady()) {
            return [];
        }

        $map = [];
        foreach (self::query()->get(['target_id', 'incident_type', 'condition_key']) as $row) {
            $map[$row->target_id.'|'.$row->incident_type.'|'.$row->condition_key] = true;
        }

        return $map;
    }

    /**
     * @param  list<string>  $identities
     */
    public static function conditionKeyForInconclusiveContent(array $identities): string
    {
        $clean = array_values(array_unique(array_filter(array_map('trim', $identities), static fn (string $v): bool => $v !== '')));
        sort($clean);

        return 'content_inconclusive:'.implode(',', $clean);
    }

    public static function conditionKeyForAvailability(string $targetPath, string $classification): string
    {
        return 'availability:'.$targetPath.':'.$classification;
    }

    public static function conditionKeyForCertificate(string $classification): string
    {
        return 'certificate:'.$classification;
    }
}
