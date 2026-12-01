<?php

namespace App\Reports;

use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

final readonly class ReportFilter
{
    public const TIMEZONE = 'Asia/Jakarta';

    public function __construct(
        public CarbonImmutable $fromUtc,
        public CarbonImmutable $toExclusiveUtc,
        /** @var array<int, int> */
        public array $targetIds = [],
        public ?string $category = null,
        public ?string $reviewStatus = null,
        public string $fromLocal = '',
        public string $toLocal = '',
    ) {}

    /** @param array<string, mixed> $data */
    public static function fromValidated(array $data): self
    {
        $fromLocal = (string) ($data['from'] ?? '');
        $toLocal = (string) ($data['to'] ?? '');
        $from = CarbonImmutable::createFromFormat('!Y-m-d', $fromLocal, self::TIMEZONE);
        $to = CarbonImmutable::createFromFormat('!Y-m-d', $toLocal, self::TIMEZONE);

        if (! $from instanceof CarbonImmutable || ! $to instanceof CarbonImmutable || $to->lt($from) || $from->diffInDays($to) >= (int) config('reports.limits.days', 31)) {
            throw ValidationException::withMessages(['to' => 'Rentang laporan maksimal 31 hari.']);
        }

        $targetIds = $data['target_ids'] ?? ($data['target_id'] ?? []);
        $targetIds = is_array($targetIds) ? $targetIds : [$targetIds];

        return new self(
            fromUtc: $from->startOfDay()->utc(),
            toExclusiveUtc: $to->addDay()->startOfDay()->utc(),
            targetIds: array_values(array_filter(array_map('intval', $targetIds), static fn (int $id): bool => $id > 0)),
            category: isset($data['category']) && $data['category'] !== '' ? (string) $data['category'] : null,
            reviewStatus: isset($data['review_status']) && $data['review_status'] !== '' ? (string) $data['review_status'] : null,
            fromLocal: $from->format('Y-m-d'),
            toLocal: $to->format('Y-m-d'),
        );
    }

    public static function fromRequest(Request $request): self
    {
        $today = CarbonImmutable::now(self::TIMEZONE)->startOfDay();
        $request->mergeIfMissing([
            'from' => $today->subDays(30)->format('Y-m-d'),
            'to' => $today->format('Y-m-d'),
        ]);

        $data = $request->validate([
            'from' => ['required', 'date_format:Y-m-d'],
            'to' => ['required', 'date_format:Y-m-d'],
            'target_id' => ['nullable', 'integer', 'exists:targets,id'],
            'target_ids' => ['nullable', 'array'],
            'target_ids.*' => ['integer', 'exists:targets,id'],
            'category' => ['nullable', 'string', 'max:100'],
            'review_status' => ['nullable', 'in:needs_review,confirmed,dismissed,resolved'],
        ]);

        return self::fromValidated($data);
    }
}
