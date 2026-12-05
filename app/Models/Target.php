<?php

namespace App\Models;

use Database\Factories\TargetFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Facades\DB;

class Target extends Model
{
    /** @use HasFactory<TargetFactory> */
    use HasFactory;

    protected $attributes = [
        'is_active' => false,
        'version' => 0,
    ];

    protected $fillable = [
        'host',
        'path',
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

    public function setPathAttribute(?string $value): void
    {
        $trimmed = trim((string) $value);
        $this->attributes['path'] = $trimmed === '' ? '/' : $trimmed;
    }

    public function normalizedPath(): string
    {
        $path = $this->getAttribute('path');

        return is_string($path) && $path !== '' ? $path : '/';
    }

    public function entryUrl(): string
    {
        return 'https://'.$this->host.$this->normalizedPath();
    }

    /** @return HasMany<Scan, $this> */
    public function scans(): HasMany
    {
        return $this->hasMany(Scan::class);
    }

    /** @return HasMany<Finding, $this> */
    public function findings(): HasMany
    {
        return $this->hasMany(Finding::class);
    }

    /** @return HasOne<Scan, $this> */
    public function latestScan(): HasOne
    {
        return $this->hasOne(Scan::class)->latestOfMany();
    }

    /** @param Builder<static> $query
     * @return Builder<static>
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    /** @param Builder<static> $query
     * @return Builder<static>
     */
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
