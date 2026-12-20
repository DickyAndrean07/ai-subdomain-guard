<?php

declare(strict_types=1);

namespace App\Models;

use DomainException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ReviewEvent extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'finding_id',
        'actor_id',
        'actor_identifier',
        'from_status',
        'to_status',
        'note',
        'created_at',
    ];

    protected static function booted(): void
    {
        static::updating(static function (): never {
            throw new DomainException('ReviewEvent bersifat append-only dan tidak dapat diubah.');
        });

        static::deleting(static function (): never {
            throw new DomainException('ReviewEvent bersifat append-only dan tidak dapat dihapus.');
        });
    }

    protected function casts(): array
    {
        return [
            'created_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Finding, $this> */
    public function finding(): BelongsTo
    {
        return $this->belongsTo(Finding::class);
    }

    /** @return BelongsTo<User, $this> */
    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }
}
