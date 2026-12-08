<?php

declare(strict_types=1);

namespace App\Reports;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

final readonly class ReportFilter
{
    public const TIMEZONE = 'Asia/Jakarta';

    public const PERIOD_DAILY = 'daily';

    public const PERIOD_WEEKLY = 'weekly';

    public const PERIOD_MONTHLY = 'monthly';

    public const PERIOD_CUSTOM = 'custom';

    /** @var list<string> */
    public const PERIODS = [
        self::PERIOD_DAILY,
        self::PERIOD_WEEKLY,
        self::PERIOD_MONTHLY,
        self::PERIOD_CUSTOM,
    ];

    public const TYPE_ALL = 'all';

    public const TYPE_JUDOL = 'judol';

    public const TYPE_AVAILABILITY = 'availability';

    public const TYPE_CERTIFICATE = 'certificate';

    /** @var list<string> */
    public const TYPES = [
        self::TYPE_ALL,
        self::TYPE_JUDOL,
        self::TYPE_AVAILABILITY,
        self::TYPE_CERTIFICATE,
    ];

    public function __construct(
        public CarbonImmutable $fromUtc,
        public CarbonImmutable $toExclusiveUtc,
        /** @var array<int, int> */
        public array $targetIds = [],
        public ?string $category = null,
        public ?string $reviewStatus = null,
        public string $fromLocal = '',
        public string $toLocal = '',
        public string $period = self::PERIOD_CUSTOM,
        public string $anchorLocal = '',
        public string $reportType = self::TYPE_ALL,
        public ?string $selectedDay = null,
    ) {}

    /** @param array<string, mixed> $data */
    public static function fromValidated(array $data): self
    {
        $rawPeriod = isset($data['period']) && is_string($data['period']) && in_array($data['period'], self::PERIODS, true)
            ? $data['period']
            : self::PERIOD_CUSTOM;

        $reportType = isset($data['type']) && is_string($data['type']) && in_array($data['type'], self::TYPES, true)
            ? $data['type']
            : self::TYPE_ALL;

        if ($rawPeriod !== self::PERIOD_CUSTOM) {
            $anchorRaw = (string) ($data['anchor'] ?? ($data['to'] ?? ($data['from'] ?? CarbonImmutable::now(self::TIMEZONE)->format('Y-m-d'))));
            $anchor = CarbonImmutable::createFromFormat('!Y-m-d', $anchorRaw, self::TIMEZONE);
            if (! $anchor instanceof CarbonImmutable) {
                throw ValidationException::withMessages(['anchor' => 'Tanggal acuan periode tidak valid.']);
            }

            [$from, $to] = match ($rawPeriod) {
                self::PERIOD_DAILY => [$anchor->startOfDay(), $anchor->startOfDay()],
                self::PERIOD_WEEKLY => [
                    $anchor->startOfWeek(CarbonInterface::MONDAY)->startOfDay(),
                    $anchor->startOfWeek(CarbonInterface::MONDAY)->addDays(6)->startOfDay(),
                ],
                self::PERIOD_MONTHLY => [
                    $anchor->startOfMonth()->startOfDay(),
                    $anchor->endOfMonth()->startOfDay(),
                ],
            };
            $anchorLocal = $anchor->format('Y-m-d');
        } else {
            $fromLocal = (string) ($data['from'] ?? '');
            $toLocal = (string) ($data['to'] ?? '');
            $from = CarbonImmutable::createFromFormat('!Y-m-d', $fromLocal, self::TIMEZONE);
            $to = CarbonImmutable::createFromFormat('!Y-m-d', $toLocal, self::TIMEZONE);

            if (! $from instanceof CarbonImmutable || ! $to instanceof CarbonImmutable || $to->lt($from) || $from->diffInDays($to) >= (int) config('reports.limits.days', 31)) {
                throw ValidationException::withMessages(['to' => 'Rentang laporan maksimal 31 hari.']);
            }
            $anchorLocal = $to->format('Y-m-d');
        }

        $targetIds = $data['target_ids'] ?? ($data['target_id'] ?? []);
        $targetIds = is_array($targetIds) ? $targetIds : [$targetIds];

        $fromStr = $from->format('Y-m-d');
        $toStr = $to->format('Y-m-d');

        $selectedDay = null;
        if (isset($data['day']) && is_string($data['day']) && $data['day'] !== '') {
            $parsedDay = CarbonImmutable::createFromFormat('!Y-m-d', $data['day'], self::TIMEZONE);
            if ($parsedDay instanceof CarbonImmutable) {
                $dayStr = $parsedDay->format('Y-m-d');
                if ($dayStr >= $fromStr && $dayStr <= $toStr) {
                    $selectedDay = $dayStr;
                }
            }
        }

        return new self(
            fromUtc: $from->startOfDay()->utc(),
            toExclusiveUtc: $to->addDay()->startOfDay()->utc(),
            targetIds: array_values(array_filter(array_map('intval', $targetIds), static fn (int $id): bool => $id > 0)),
            category: isset($data['category']) && $data['category'] !== '' ? (string) $data['category'] : null,
            reviewStatus: isset($data['review_status']) && $data['review_status'] !== '' ? (string) $data['review_status'] : null,
            fromLocal: $fromStr,
            toLocal: $toStr,
            period: $rawPeriod,
            anchorLocal: $anchorLocal,
            reportType: $reportType,
            selectedDay: $selectedDay,
        );
    }

    public static function fromRequest(Request $request): self
    {
        $today = CarbonImmutable::now(self::TIMEZONE)->startOfDay();
        $hasExplicitDates = $request->filled('from') || $request->filled('to');
        $hasPeriod = $request->filled('period');

        if (! $hasPeriod && ! $hasExplicitDates) {
            $request->merge([
                'period' => self::PERIOD_MONTHLY,
                'anchor' => $today->format('Y-m-d'),
            ]);
        } elseif (! $hasPeriod) {
            $request->merge([
                'period' => self::PERIOD_CUSTOM,
            ]);
            $request->mergeIfMissing([
                'from' => $request->input('to', $today->format('Y-m-d')),
                'to' => $request->input('from', $today->format('Y-m-d')),
            ]);
        } else {
            $period = (string) $request->input('period');
            if ($period === self::PERIOD_CUSTOM) {
                $request->mergeIfMissing([
                    'from' => $today->subDays(30)->format('Y-m-d'),
                    'to' => $today->format('Y-m-d'),
                ]);
            } else {
                $request->mergeIfMissing([
                    'anchor' => $request->input('to', $request->input('from', $today->format('Y-m-d'))),
                ]);
            }
        }

        $data = $request->validate([
            'period' => ['required', 'in:daily,weekly,monthly,custom'],
            'anchor' => ['nullable', 'date_format:Y-m-d'],
            'from' => ['required_if:period,custom', 'nullable', 'date_format:Y-m-d'],
            'to' => ['required_if:period,custom', 'nullable', 'date_format:Y-m-d'],
            'type' => ['nullable', 'in:all,judol,availability,certificate'],
            'day' => ['nullable', 'date_format:Y-m-d'],
            'target_id' => ['nullable', 'integer', 'exists:targets,id'],
            'target_ids' => ['nullable', 'array'],
            'target_ids.*' => ['integer', 'exists:targets,id'],
            'category' => ['nullable', 'string', 'max:100'],
            'review_status' => ['nullable', 'in:needs_review,confirmed,dismissed,resolved'],
        ]);

        return self::fromValidated($data);
    }

    public function includesJudol(): bool
    {
        return $this->reportType === self::TYPE_ALL || $this->reportType === self::TYPE_JUDOL;
    }

    public function includesAvailability(): bool
    {
        return $this->reportType === self::TYPE_ALL || $this->reportType === self::TYPE_AVAILABILITY;
    }

    public function includesCertificate(): bool
    {
        return $this->reportType === self::TYPE_ALL || $this->reportType === self::TYPE_CERTIFICATE;
    }

    public function periodLabel(): string
    {
        return match ($this->period) {
            self::PERIOD_DAILY => 'Harian (WIB)',
            self::PERIOD_WEEKLY => 'Mingguan (Senin–Minggu WIB)',
            self::PERIOD_MONTHLY => 'Bulanan (Bulan Kalender WIB)',
            default => 'Rentang tanggal manual (WIB)',
        };
    }

    public function reportTypeLabel(): string
    {
        return match ($this->reportType) {
            self::TYPE_JUDOL => 'Indikasi judol/SEO spam',
            self::TYPE_AVAILABILITY => 'Ketersediaan akses',
            self::TYPE_CERTIFICATE => 'Sertifikat SSL/TLS',
            default => 'Semua jenis (terpisah)',
        };
    }

    public function forSingleDay(string $dayLocal): self
    {
        $day = CarbonImmutable::createFromFormat('!Y-m-d', $dayLocal, self::TIMEZONE);
        if (! $day instanceof CarbonImmutable) {
            throw ValidationException::withMessages(['day' => 'Tanggal rincian tidak valid.']);
        }

        return new self(
            fromUtc: $day->startOfDay()->utc(),
            toExclusiveUtc: $day->addDay()->startOfDay()->utc(),
            targetIds: $this->targetIds,
            category: $this->category,
            reviewStatus: $this->reviewStatus,
            fromLocal: $day->format('Y-m-d'),
            toLocal: $day->format('Y-m-d'),
            period: self::PERIOD_DAILY,
            anchorLocal: $day->format('Y-m-d'),
            reportType: $this->reportType,
            selectedDay: $day->format('Y-m-d'),
        );
    }

    public function shiftedAnchor(int $direction): string
    {
        $step = $direction >= 0 ? 1 : -1;
        $anchor = CarbonImmutable::createFromFormat('!Y-m-d', $this->anchorLocal !== '' ? $this->anchorLocal : $this->toLocal, self::TIMEZONE)
            ?: CarbonImmutable::now(self::TIMEZONE)->startOfDay();

        return match ($this->period) {
            self::PERIOD_DAILY => $anchor->addDays($step)->format('Y-m-d'),
            self::PERIOD_WEEKLY => $anchor->addWeeks($step)->format('Y-m-d'),
            self::PERIOD_MONTHLY => $anchor->startOfMonth()->addMonths($step)->format('Y-m-d'),
            default => $anchor->addDays($step * max(1, (int) $anchor->diffInDays(CarbonImmutable::createFromFormat('!Y-m-d', $this->fromLocal, self::TIMEZONE) ?: $anchor) + 1))->format('Y-m-d'),
        };
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    public function toQueryParams(array $overrides = []): array
    {
        $period = isset($overrides['period']) && is_string($overrides['period']) ? $overrides['period'] : $this->period;
        $params = [
            'period' => $period,
            'type' => $overrides['type'] ?? $this->reportType,
        ];

        if ($period === self::PERIOD_CUSTOM) {
            $params['from'] = $overrides['from'] ?? $this->fromLocal;
            $params['to'] = $overrides['to'] ?? $this->toLocal;
        } else {
            $params['anchor'] = $overrides['anchor'] ?? ($this->anchorLocal !== '' ? $this->anchorLocal : $this->toLocal);
        }

        if ($this->targetIds !== []) {
            if (count($this->targetIds) === 1) {
                $params['target_id'] = $this->targetIds[0];
            } else {
                $params['target_ids'] = $this->targetIds;
            }
        }
        if ($this->category !== null) {
            $params['category'] = $this->category;
        }
        if ($this->reviewStatus !== null) {
            $params['review_status'] = $this->reviewStatus;
        }

        foreach ($overrides as $key => $value) {
            if ($value === null || $value === '') {
                unset($params[$key]);
            } else {
                $params[$key] = $value;
            }
        }

        return $params;
    }
}
