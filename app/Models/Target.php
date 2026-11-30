<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Facades\DB;

class Target extends Model
{
    use HasFactory;

    protected $attributes = [
        'is_active' => false,
        'version' => 0,
    ];

    protected $fillable = [
        'host',
        'label',
        'scope_notes',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
        ];
    }

    /**
     * Mutator untuk memastikan host tersimpan dalam huruf kecil dan bersih dari whitespace.
     */
    public function setHostAttribute(string $value): void
    {
        $this->attributes['host'] = strtolower(trim($value));
    }

    public function scans(): HasMany
    {
        return $this->hasMany(Scan::class);
    }

    public function findings(): HasMany
    {
        return $this->hasMany(Finding::class);
    }

    public function latestScan(): HasOne
    {
        return $this->hasOne(Scan::class)->latestOfMany();
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    public function scopeArchived(Builder $query): Builder
    {
        return $query->where('is_active', false);
    }

    public function archive(): bool
    {
        $updated = static::whereKey($this->id)->where('version', $this->version)
            ->where('is_active', true)->update(['is_active' => false, 'version' => DB::raw('version + 1')]);
        if ($updated) {
            $this->refresh();
        }

        return (bool) $updated;
    }

    public function activate(): bool
    {
        if (! is_string($this->scope_notes) || preg_match('/\S/u', $this->scope_notes) !== 1) {
            return false;
        }

        $updated = static::whereKey($this->id)->where('version', $this->version)
            ->where('is_active', false)->where('scope_notes', $this->scope_notes)
            ->update(['is_active' => true, 'version' => DB::raw('version + 1')]);
        if ($updated) {
            $this->refresh();
        }

        return (bool) $updated;
    }
}
