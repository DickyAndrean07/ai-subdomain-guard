<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $target_id
 * @property string $path
 * @property string|null $label
 */
class TargetPage extends Model
{
    protected $fillable = [
        'target_id',
        'path',
        'label',
    ];

    /** @return BelongsTo<Target, $this> */
    public function target(): BelongsTo
    {
        return $this->belongsTo(Target::class);
    }
}
