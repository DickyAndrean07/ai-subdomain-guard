<?php

namespace App\Models;

use App\Support\ServiceCategory;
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
        'service_category',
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

    public function displayName(): string
    {
        $label = trim((string) ($this->getAttribute('label') ?? ''));

        return $label !== '' ? $label : $this->host;
    }

    /**
     * @return array{key: string, label: string, color: string}
     */
    public function serviceCategoryMeta(): array
    {
        $raw = $this->getAttribute('service_category');

        return ServiceCategory::metaFor(is_string($raw) ? $raw : null);
    }

    /** @return HasMany<TargetPage, $this> */
    public function pages(): HasMany
    {
        return $this->hasMany(TargetPage::class)->orderBy('id');
    }

    /** @return HasMany<AvailabilityCheck, $this> */
    public function availabilityChecks(): HasMany
    {
        return $this->hasMany(AvailabilityCheck::class)->latest('id');
    }

    /** @return HasMany<CertificateCheck, $this> */
    public function certificateChecks(): HasMany
    {
        return $this->hasMany(CertificateCheck::class)->latest('id');
    }

    /**
     * @return list<array{id: int|null, is_primary: bool, path: string, url: string, label: string|null}>
     */
    public function registeredPages(): array
    {
        $primaryPath = $this->normalizedPath();
        $list = [
            [
                'id' => null,
                'is_primary' => true,
                'path' => $primaryPath,
                'url' => 'https://'.$this->host.$primaryPath,
                'label' => 'Halaman utama',
            ],
        ];

        $seen = [$primaryPath => true];
        $extraPages = $this->relationLoaded('pages') ? $this->pages : $this->pages()->get();
        foreach ($extraPages as $page) {
            if (isset($seen[$page->path])) {
                continue;
            }
            $seen[$page->path] = true;
            $list[] = [
                'id' => $page->id,
                'is_primary' => false,
                'path' => $page->path,
                'url' => 'https://'.$this->host.$page->path,
                'label' => $page->label,
            ];
        }

        return $list;
    }

    public function registeredPageCount(): int
    {
        return count($this->registeredPages());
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

    /** @return HasOne<Scan, $this> */
    public function latestEvaluatedScan(): HasOne
    {
        return $this->hasOne(Scan::class)->ofMany(
            ['id' => 'max'],
            static function (Builder $query): void {
                $query->whereIn('status', ['completed', 'partial', 'failed']);
            }
        );
    }

    /** @return HasOne<AvailabilityCheck, $this> */
    public function latestAvailabilityCheck(): HasOne
    {
        return $this->hasOne(AvailabilityCheck::class)->ofMany(
            ['id' => 'max'],
            static function (Builder $query): void {
                $query->whereIn('status', ['completed', 'failed']);
            }
        );
    }

    /** @return HasOne<CertificateCheck, $this> */
    public function latestCertificateCheck(): HasOne
    {
        return $this->hasOne(CertificateCheck::class)->ofMany(
            ['id' => 'max'],
            static function (Builder $query): void {
                $query->whereIn('status', ['completed', 'failed']);
            }
        );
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
        $updated = static::whereKey($this->id)->where('version', $this->version)
            ->where('is_active', false)
            ->update(['is_active' => true, 'version' => DB::raw('version + 1')]);
        if ($updated) {
            $this->refresh();
        }

        return (bool) $updated;
    }
}
