<?php

declare(strict_types=1);

namespace App\Reports;

use App\Models\AvailabilityCheck;
use App\Models\CertificateCheck;
use App\Models\Finding;
use App\Models\FindingOccurrence;
use App\Models\Scan;
use App\Scanning\DatasetGuard;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Schema;

final class ScanReportQuery
{
    public static function availabilityClassificationLabel(?string $classification): string
    {
        return match ($classification) {
            'responding' => 'Merespons',
            'responding_with_error' => 'Merespons tetapi error / akses dibatasi',
            'unreachable_from_probe' => 'Tidak dapat diakses dari titik pemeriksaan',
            default => 'Belum pasti',
        };
    }

    public static function certificateClassificationLabel(?string $classification): string
    {
        return match ($classification) {
            'valid' => 'Valid',
            'expiring_soon' => 'Mendekati kedaluwarsa',
            'invalid' => 'Tidak valid',
            default => 'Belum pasti',
        };
    }

    /**
     * @return array{
     *     dataset_mode: string,
     *     filters: array<string, mixed>,
     *     metrics: array<string, int>,
     *     scan_lifecycle: array<int, array{status: string, trigger: string, count: int}>,
     *     review_statuses: array<int, array{status: string, count: int}>,
     *     health_summary: array{
     *         availability: array{total: int, by_classification: array<int, array{classification: string, label: string, count: int}>},
     *         certificate: array{total: int, by_classification: array<int, array{classification: string, label: string, count: int}>}
     *     },
     *     daily_recap: list<array{
     *         date: string,
     *         date_label: string,
     *         scans: int,
     *         new_findings: int,
     *         repeat_occurrences: int,
     *         occurrences: int,
     *         evidence: int,
     *         availability_total: int,
     *         availability_by_classification: array<string, int>,
     *         certificate_total: int,
     *         certificate_by_classification: array<string, int>
     *     }>
     * }
     */
    public function summary(ReportFilter $filter): array
    {
        $scans = $this->scans($filter);
        $newFindings = $this->newFindings($filter);
        $occurrences = $this->occurrences($filter);

        $scanLifecycle = (clone $scans)->toBase()->selectRaw('status, trigger, COUNT(*) as aggregate_count')
            ->groupBy('status', 'trigger')->orderBy('status')->get()
            ->map(static fn (object $row): array => ['status' => (string) $row->status, 'trigger' => (string) $row->trigger, 'count' => (int) $row->aggregate_count])->values()->all();
        $reviewStatuses = (clone $newFindings)->toBase()->selectRaw('review_status, COUNT(*) as aggregate_count')
            ->groupBy('review_status')->orderBy('review_status')->get()
            ->map(static fn (object $row): array => ['status' => (string) $row->review_status, 'count' => (int) $row->aggregate_count])->values()->all();

        $availabilitySummary = $this->availabilitySummary($filter);
        $certificateSummary = $this->certificateSummary($filter);
        $dailyComputation = $this->computeDailyRecap($filter);

        return [
            'dataset_mode' => app(DatasetGuard::class)->diagnose('public') === null ? 'public' : 'fixture',
            'filters' => $this->filters($filter),
            'metrics' => [
                'scans' => (clone $scans)->count(),
                'matching_scans' => (clone $occurrences)->distinct('scan_id')->count('scan_id'),
                'new_findings' => (clone $newFindings)->distinct('findings.id')->count('findings.id'),
                'repeat_occurrences' => $dailyComputation['total_repeat_occurrences'],
                'occurrences' => (clone $occurrences)->count(),
                'evidence' => (clone $occurrences)->whereNotNull('finding_occurrences.observation_id')->count(),
            ],
            'scan_lifecycle' => $scanLifecycle,
            'review_statuses' => $reviewStatuses,
            'health_summary' => [
                'availability' => $availabilitySummary,
                'certificate' => $certificateSummary,
            ],
            'daily_recap' => $dailyComputation['daily_recap'],
        ];
    }

    /**
     * @param  array{
     *     dataset_mode: string,
     *     filters: array<string, mixed>,
     *     metrics: array<string, int>,
     *     scan_lifecycle: array<int, array{status: string, trigger: string, count: int}>,
     *     review_statuses: array<int, array{status: string, count: int}>,
     *     health_summary: array{
     *         availability: array{total: int, by_classification: array<int, array{classification: string, label: string, count: int}>},
     *         certificate: array{total: int, by_classification: array<int, array{classification: string, label: string, count: int}>}
     *     },
     *     daily_recap: list<array{
     *         date: string,
     *         date_label: string,
     *         scans: int,
     *         new_findings: int,
     *         repeat_occurrences: int,
     *         occurrences: int,
     *         evidence: int,
     *         availability_total: int,
     *         availability_by_classification: array<string, int>,
     *         certificate_total: int,
     *         certificate_by_classification: array<string, int>
     *     }>
     * }|null  $summary
     * @return array{
     *     dataset_mode: string,
     *     filters: array<string, mixed>,
     *     metrics: array<string, int>,
     *     scan_lifecycle: array<int, array{status: string, trigger: string, count: int}>,
     *     review_statuses: array<int, array{status: string, count: int}>,
     *     health_summary: array{
     *         availability: array{total: int, by_classification: array<int, array{classification: string, label: string, count: int}>},
     *         certificate: array{total: int, by_classification: array<int, array{classification: string, label: string, count: int}>}
     *     },
     *     daily_recap: list<array{
     *         date: string,
     *         date_label: string,
     *         scans: int,
     *         new_findings: int,
     *         repeat_occurrences: int,
     *         occurrences: int,
     *         evidence: int,
     *         availability_total: int,
     *         availability_by_classification: array<string, int>,
     *         certificate_total: int,
     *         certificate_by_classification: array<string, int>
     *     }>,
     *     findings: Collection<int, Finding>,
     *     occurrences: Collection<int, FindingOccurrence>,
     *     occurrence_is_repeat: array<int, bool>,
     *     evidence: Collection<int, FindingOccurrence>,
     *     availability_checks: Collection<int, AvailabilityCheck>,
     *     certificate_checks: Collection<int, CertificateCheck>
     * }
     */
    public function dataset(ReportFilter $filter, ?array $summary = null): array
    {
        $summary ??= $this->summary($filter);

        /** @var Collection<int, Finding> $findings */
        $findings = $filter->includesJudol()
            ? $this->newFindings($filter)->select([
                'findings.id', 'findings.target_id', 'findings.category', 'findings.severity',
                'findings.review_status', 'findings.first_seen_at', 'findings.last_seen_at',
            ])->with('target:id,host,label')->orderBy('findings.id')->get()
            : new Collection;

        /** @var Collection<int, FindingOccurrence> $occurrences */
        $occurrences = $filter->includesJudol()
            ? $this->occurrences($filter)->select([
                'finding_occurrences.id', 'finding_occurrences.finding_id', 'finding_occurrences.scan_id',
                'finding_occurrences.observation_id', 'finding_occurrences.evidence_snippet',
            ])->with([
                'finding:id,target_id,category,severity,review_status,first_seen_at',
                'finding.target:id,host,label',
                'scan:id,target_id,started_at,status,trigger',
                'observation:id,scan_id,identity,html_title,selected_text_snippet,analysis_status,analysis_reason',
            ])->orderBy('finding_occurrences.id')->get()
            : new Collection;

        $occurrenceIsRepeat = $this->classifyOccurrenceRepeats($occurrences);
        $evidence = $occurrences->filter(static fn (FindingOccurrence $occurrence): bool => $occurrence->observation !== null)->values();

        /** @var Collection<int, AvailabilityCheck> $availabilityChecks */
        $availabilityChecks = ($filter->includesAvailability() && Schema::hasTable('availability_checks'))
            ? $this->availabilityChecks($filter)
                ->with('target:id,host,label')
                ->orderByRaw('COALESCE(finished_at, created_at) DESC')
                ->orderByDesc('id')
                ->get()
            : new Collection;

        /** @var Collection<int, CertificateCheck> $certificateChecks */
        $certificateChecks = ($filter->includesCertificate() && Schema::hasTable('certificate_checks'))
            ? $this->certificateChecks($filter)
                ->with('target:id,host,label')
                ->orderByRaw('COALESCE(checked_at, finished_at, created_at) DESC')
                ->orderByDesc('id')
                ->get()
            : new Collection;

        return [
            ...$summary,
            'findings' => $findings,
            'occurrences' => $occurrences,
            'occurrence_is_repeat' => $occurrenceIsRepeat,
            'evidence' => $evidence,
            'availability_checks' => $availabilityChecks,
            'certificate_checks' => $certificateChecks,
        ];
    }

    /**
     * @return array{
     *     day_local: string,
     *     day_label: string,
     *     summary: array<string, mixed>,
     *     findings: Collection<int, Finding>,
     *     occurrences: Collection<int, FindingOccurrence>,
     *     occurrence_is_repeat: array<int, bool>,
     *     availability_checks: Collection<int, AvailabilityCheck>,
     *     certificate_checks: Collection<int, CertificateCheck>
     * }
     */
    public function dayDetail(ReportFilter $filter, string $dayLocal): array
    {
        $dayFilter = $filter->forSingleDay($dayLocal);
        $dayDataset = $this->dataset($dayFilter);
        $parsed = CarbonImmutable::createFromFormat('!Y-m-d', $dayLocal, ReportFilter::TIMEZONE);

        return [
            'day_local' => $dayLocal,
            'day_label' => $parsed instanceof CarbonImmutable ? $parsed->translatedFormat('d M Y') : $dayLocal,
            'summary' => $dayDataset,
            'findings' => $dayDataset['findings'],
            'occurrences' => $dayDataset['occurrences'],
            'occurrence_is_repeat' => $dayDataset['occurrence_is_repeat'],
            'availability_checks' => $dayDataset['availability_checks'],
            'certificate_checks' => $dayDataset['certificate_checks'],
        ];
    }

    /** @return LengthAwarePaginator<int, Finding> */
    public function paginateFindings(ReportFilter $filter, int $perPage = 50, int $page = 1): LengthAwarePaginator
    {
        return $this->newFindings($filter)->select([
            'findings.id', 'findings.target_id', 'findings.category', 'findings.severity',
            'findings.review_status', 'findings.first_seen_at', 'findings.last_seen_at',
        ])->with('target:id,host,label')->orderBy('findings.id')->paginate($perPage, ['*'], 'findings_page', $page);
    }

    /** @return LengthAwarePaginator<int, FindingOccurrence> */
    public function paginateOccurrences(ReportFilter $filter, int $perPage = 100, int $page = 1): LengthAwarePaginator
    {
        return $this->occurrences($filter)->select([
            'finding_occurrences.id', 'finding_occurrences.finding_id', 'finding_occurrences.scan_id',
            'finding_occurrences.observation_id', 'finding_occurrences.evidence_snippet',
        ])->with([
            'finding:id,target_id,category,review_status,first_seen_at',
            'finding.target:id,host,label',
            'scan:id,started_at',
            'observation:id,scan_id,identity,selected_text_snippet',
        ])->orderBy('finding_occurrences.id')
            ->paginate($perPage, ['*'], 'occurrences_page', $page);
    }

    /** @return LengthAwarePaginator<int, AvailabilityCheck> */
    public function paginateAvailabilityChecks(ReportFilter $filter, int $perPage = 50, int $page = 1): LengthAwarePaginator
    {
        if (! Schema::hasTable('availability_checks')) {
            return new \Illuminate\Pagination\LengthAwarePaginator([], 0, $perPage, $page, ['pageName' => 'availability_page']);
        }

        return $this->availabilityChecks($filter)
            ->with('target:id,host,label')
            ->orderByRaw('COALESCE(finished_at, created_at) DESC')
            ->orderByDesc('id')
            ->paginate($perPage, ['*'], 'availability_page', $page);
    }

    /** @return LengthAwarePaginator<int, CertificateCheck> */
    public function paginateCertificateChecks(ReportFilter $filter, int $perPage = 50, int $page = 1): LengthAwarePaginator
    {
        if (! Schema::hasTable('certificate_checks')) {
            return new \Illuminate\Pagination\LengthAwarePaginator([], 0, $perPage, $page, ['pageName' => 'certificate_page']);
        }

        return $this->certificateChecks($filter)
            ->with('target:id,host,label')
            ->orderByRaw('COALESCE(checked_at, finished_at, created_at) DESC')
            ->orderByDesc('id')
            ->paginate($perPage, ['*'], 'certificate_page', $page);
    }

    /**
     * @param  Collection<int, FindingOccurrence>  $occurrences
     * @return array<int, bool>
     */
    public function classifyOccurrenceRepeats(Collection $occurrences): array
    {
        $seenInitialOnFirstDay = [];
        $result = [];

        $ordered = $occurrences->sortBy(static function (FindingOccurrence $occ): string {
            $started = $occ->scan?->started_at;
            $ts = $started instanceof CarbonInterface ? $started->utc()->format('Y-m-d H:i:s') : '9999-12-31 23:59:59';

            return $ts.'-'.str_pad((string) $occ->id, 12, '0', STR_PAD_LEFT);
        });

        foreach ($ordered as $occ) {
            $finding = $occ->finding;
            $scanStarted = $occ->scan?->started_at;
            if (! $finding instanceof Finding || ! $scanStarted instanceof CarbonInterface) {
                $result[(int) $occ->id] = false;

                continue;
            }

            $scanWibDay = $scanStarted->copy()->timezone(ReportFilter::TIMEZONE)->format('Y-m-d');
            $firstSeenWibDay = $finding->first_seen_at instanceof CarbonInterface
                ? $finding->first_seen_at->copy()->timezone(ReportFilter::TIMEZONE)->format('Y-m-d')
                : null;

            if ($firstSeenWibDay !== null && $firstSeenWibDay === $scanWibDay && ! isset($seenInitialOnFirstDay[$finding->id])) {
                $seenInitialOnFirstDay[$finding->id] = true;
                $result[(int) $occ->id] = false;
            } else {
                $result[(int) $occ->id] = true;
            }
        }

        return $result;
    }

    /**
     * @return array{
     *     total_repeat_occurrences: int,
     *     daily_recap: list<array{
     *         date: string,
     *         date_label: string,
     *         scans: int,
     *         new_findings: int,
     *         repeat_occurrences: int,
     *         occurrences: int,
     *         evidence: int,
     *         availability_total: int,
     *         availability_by_classification: array<string, int>,
     *         certificate_total: int,
     *         certificate_by_classification: array<string, int>
     *     }>
     * }
     */
    private function computeDailyRecap(ReportFilter $filter): array
    {
        /** @var array<string, array{
         *     date: string,
         *     date_label: string,
         *     scans: int,
         *     new_findings: int,
         *     repeat_occurrences: int,
         *     occurrences: int,
         *     evidence: int,
         *     availability_total: int,
         *     availability_by_classification: array<string, int>,
         *     certificate_total: int,
         *     certificate_by_classification: array<string, int>
         * }> $days
         */
        $days = [];
        $totalRepeatOccurrences = 0;

        // 1. Scans & Judol findings/occurrences (lightweight scalar projections, no heavy snippets!)
        $scanRows = (clone $this->scans($filter))->toBase()->select(['started_at'])->get();
        foreach ($scanRows as $row) {
            if (is_string($row->started_at) && $row->started_at !== '') {
                $day = CarbonImmutable::parse($row->started_at, 'UTC')->timezone(ReportFilter::TIMEZONE)->format('Y-m-d');
                if ($filter->includesJudol()) {
                    $days[$day] ??= $this->emptyDailyRow($day);
                    $days[$day]['scans']++;
                }
            }
        }

        $findingRows = (clone $this->newFindings($filter))->toBase()->select(['findings.id', 'findings.first_seen_at'])->get();
        foreach ($findingRows as $row) {
            if (is_string($row->first_seen_at) && $row->first_seen_at !== '') {
                $day = CarbonImmutable::parse($row->first_seen_at, 'UTC')->timezone(ReportFilter::TIMEZONE)->format('Y-m-d');
                if ($filter->includesJudol()) {
                    $days[$day] ??= $this->emptyDailyRow($day);
                    $days[$day]['new_findings']++;
                }
            }
        }

        $occurrenceRows = (clone $this->occurrences($filter))
            ->toBase()
            ->join('scans', 'scans.id', '=', 'finding_occurrences.scan_id')
            ->join('findings', 'findings.id', '=', 'finding_occurrences.finding_id')
            ->select([
                'finding_occurrences.id',
                'finding_occurrences.finding_id',
                'finding_occurrences.observation_id',
                'scans.started_at as scan_started_at',
                'findings.first_seen_at as finding_first_seen_at',
            ])
            ->orderBy('scans.started_at')
            ->orderBy('finding_occurrences.id')
            ->get();

        $seenInitialOnFirstDay = [];
        foreach ($occurrenceRows as $row) {
            if (! is_string($row->scan_started_at) || $row->scan_started_at === '') {
                continue;
            }
            $scanDay = CarbonImmutable::parse($row->scan_started_at, 'UTC')->timezone(ReportFilter::TIMEZONE)->format('Y-m-d');
            $firstDay = is_string($row->finding_first_seen_at) && $row->finding_first_seen_at !== ''
                ? CarbonImmutable::parse($row->finding_first_seen_at, 'UTC')->timezone(ReportFilter::TIMEZONE)->format('Y-m-d')
                : null;
            $findingId = (int) $row->finding_id;

            $isRepeat = true;
            if ($firstDay !== null && $firstDay === $scanDay && ! isset($seenInitialOnFirstDay[$findingId])) {
                $seenInitialOnFirstDay[$findingId] = true;
                $isRepeat = false;
            }
            if ($isRepeat) {
                $totalRepeatOccurrences++;
            }

            if ($filter->includesJudol()) {
                $days[$scanDay] ??= $this->emptyDailyRow($scanDay);
                $days[$scanDay]['occurrences']++;
                if ($isRepeat) {
                    $days[$scanDay]['repeat_occurrences']++;
                }
                if ($row->observation_id !== null) {
                    $days[$scanDay]['evidence']++;
                }
            }
        }

        // 2. B03 Availability Checks
        if ($filter->includesAvailability() && Schema::hasTable('availability_checks')) {
            $availRows = $this->availabilityChecks($filter)
                ->toBase()
                ->selectRaw("COALESCE(finished_at, created_at) as checked_ts, COALESCE(classification, 'inconclusive') as cls")
                ->get();
            foreach ($availRows as $row) {
                if (! is_string($row->checked_ts) || $row->checked_ts === '') {
                    continue;
                }
                $day = CarbonImmutable::parse($row->checked_ts, 'UTC')->timezone(ReportFilter::TIMEZONE)->format('Y-m-d');
                $cls = (string) $row->cls;
                if (! in_array($cls, ['responding', 'responding_with_error', 'unreachable_from_probe', 'inconclusive'], true)) {
                    $cls = 'inconclusive';
                }
                $days[$day] ??= $this->emptyDailyRow($day);
                $days[$day]['availability_total']++;
                $days[$day]['availability_by_classification'][$cls]++;
            }
        }

        // 3. B04 Certificate Checks
        if ($filter->includesCertificate() && Schema::hasTable('certificate_checks')) {
            $certRows = $this->certificateChecks($filter)
                ->toBase()
                ->selectRaw("COALESCE(checked_at, finished_at, created_at) as checked_ts, COALESCE(classification, 'inconclusive') as cls")
                ->get();
            foreach ($certRows as $row) {
                if (! is_string($row->checked_ts) || $row->checked_ts === '') {
                    continue;
                }
                $day = CarbonImmutable::parse($row->checked_ts, 'UTC')->timezone(ReportFilter::TIMEZONE)->format('Y-m-d');
                $cls = (string) $row->cls;
                if (! in_array($cls, ['valid', 'expiring_soon', 'invalid', 'inconclusive'], true)) {
                    $cls = 'inconclusive';
                }
                $days[$day] ??= $this->emptyDailyRow($day);
                $days[$day]['certificate_total']++;
                $days[$day]['certificate_by_classification'][$cls]++;
            }
        }

        krsort($days);

        return [
            'total_repeat_occurrences' => $totalRepeatOccurrences,
            'daily_recap' => array_values($days),
        ];
    }

    /**
     * @return array{
     *     date: string,
     *     date_label: string,
     *     scans: int,
     *     new_findings: int,
     *     repeat_occurrences: int,
     *     occurrences: int,
     *     evidence: int,
     *     availability_total: int,
     *     availability_by_classification: array<string, int>,
     *     certificate_total: int,
     *     certificate_by_classification: array<string, int>
     * }
     */
    private function emptyDailyRow(string $wibDate): array
    {
        $parsed = CarbonImmutable::createFromFormat('!Y-m-d', $wibDate, ReportFilter::TIMEZONE);

        return [
            'date' => $wibDate,
            'date_label' => $parsed instanceof CarbonImmutable ? $parsed->translatedFormat('d M Y') : $wibDate,
            'scans' => 0,
            'new_findings' => 0,
            'repeat_occurrences' => 0,
            'occurrences' => 0,
            'evidence' => 0,
            'availability_total' => 0,
            'availability_by_classification' => [
                'responding' => 0,
                'responding_with_error' => 0,
                'unreachable_from_probe' => 0,
                'inconclusive' => 0,
            ],
            'certificate_total' => 0,
            'certificate_by_classification' => [
                'valid' => 0,
                'expiring_soon' => 0,
                'invalid' => 0,
                'inconclusive' => 0,
            ],
        ];
    }

    /**
     * @return array{total: int, by_classification: array<int, array{classification: string, label: string, count: int}>}
     */
    private function availabilitySummary(ReportFilter $filter): array
    {
        if (! Schema::hasTable('availability_checks')) {
            return ['total' => 0, 'by_classification' => []];
        }

        $rows = $this->availabilityChecks($filter)
            ->toBase()
            ->selectRaw("COALESCE(classification, 'inconclusive') as cls, COUNT(*) as aggregate_count")
            ->groupBy('cls')
            ->orderBy('cls')
            ->get();

        $total = 0;
        $byClassification = [];
        foreach ($rows as $row) {
            $cls = (string) $row->cls;
            $count = (int) $row->aggregate_count;
            $total += $count;
            $byClassification[] = [
                'classification' => $cls,
                'label' => self::availabilityClassificationLabel($cls),
                'count' => $count,
            ];
        }

        return ['total' => $total, 'by_classification' => $byClassification];
    }

    /**
     * @return array{total: int, by_classification: array<int, array{classification: string, label: string, count: int}>}
     */
    private function certificateSummary(ReportFilter $filter): array
    {
        if (! Schema::hasTable('certificate_checks')) {
            return ['total' => 0, 'by_classification' => []];
        }

        $rows = $this->certificateChecks($filter)
            ->toBase()
            ->selectRaw("COALESCE(classification, 'inconclusive') as cls, COUNT(*) as aggregate_count")
            ->groupBy('cls')
            ->orderBy('cls')
            ->get();

        $total = 0;
        $byClassification = [];
        foreach ($rows as $row) {
            $cls = (string) $row->cls;
            $count = (int) $row->aggregate_count;
            $total += $count;
            $byClassification[] = [
                'classification' => $cls,
                'label' => self::certificateClassificationLabel($cls),
                'count' => $count,
            ];
        }

        return ['total' => $total, 'by_classification' => $byClassification];
    }

    /** @return array<string, mixed> */
    private function filters(ReportFilter $filter): array
    {
        return [
            'period' => $filter->period,
            'period_label' => $filter->periodLabel(),
            'anchor' => $filter->anchorLocal,
            'from' => $filter->fromLocal,
            'to' => $filter->toLocal,
            'timezone' => ReportFilter::TIMEZONE,
            'type' => $filter->reportType,
            'type_label' => $filter->reportTypeLabel(),
            'selected_day' => $filter->selectedDay,
            'target_ids' => $filter->targetIds,
            'category' => $filter->category,
            'review_status' => $filter->reviewStatus,
        ];
    }

    /** @return Builder<AvailabilityCheck> */
    private function availabilityChecks(ReportFilter $filter): Builder
    {
        return AvailabilityCheck::query()
            ->whereIn('status', ['completed', 'failed'])
            ->whereRaw('COALESCE(finished_at, created_at) >= ?', [$filter->fromUtc->format('Y-m-d H:i:s')])
            ->whereRaw('COALESCE(finished_at, created_at) < ?', [$filter->toExclusiveUtc->format('Y-m-d H:i:s')])
            ->when($filter->targetIds !== [], fn (Builder $query): Builder => $query->whereIn('target_id', $filter->targetIds));
    }

    /** @return Builder<CertificateCheck> */
    private function certificateChecks(ReportFilter $filter): Builder
    {
        return CertificateCheck::query()
            ->whereIn('status', ['completed', 'failed'])
            ->whereRaw('COALESCE(checked_at, finished_at, created_at) >= ?', [$filter->fromUtc->format('Y-m-d H:i:s')])
            ->whereRaw('COALESCE(checked_at, finished_at, created_at) < ?', [$filter->toExclusiveUtc->format('Y-m-d H:i:s')])
            ->when($filter->targetIds !== [], fn (Builder $query): Builder => $query->whereIn('target_id', $filter->targetIds));
    }

    /** @return Builder<Scan> */
    private function scans(ReportFilter $filter): Builder
    {
        return Scan::query()
            ->where('started_at', '>=', $filter->fromUtc)
            ->where('started_at', '<', $filter->toExclusiveUtc)
            ->when($filter->targetIds !== [], fn (Builder $query): Builder => $query->whereIn('target_id', $filter->targetIds));
    }

    /** @return Builder<Finding> */
    private function newFindings(ReportFilter $filter): Builder
    {
        return $this->filteredFindings($filter)
            ->where('findings.first_seen_at', '>=', $filter->fromUtc)
            ->where('findings.first_seen_at', '<', $filter->toExclusiveUtc);
    }

    /** @return Builder<Finding> */
    private function occurrenceFindings(ReportFilter $filter): Builder
    {
        return $this->filteredFindings($filter);
    }

    /** @return Builder<Finding> */
    private function filteredFindings(ReportFilter $filter): Builder
    {
        return Finding::query()
            ->when($filter->targetIds !== [], fn (Builder $query): Builder => $query->whereIn('findings.target_id', $filter->targetIds))
            ->when($filter->category, fn (Builder $query, string $category): Builder => $query->where('findings.category', $category))
            ->when($filter->reviewStatus, fn (Builder $query, string $status): Builder => $query->where('findings.review_status', $status));
    }

    /** @return Builder<FindingOccurrence> */
    private function occurrences(ReportFilter $filter): Builder
    {
        return FindingOccurrence::query()
            ->whereHas('scan', function (Builder $scan) use ($filter): void {
                $scan->where('started_at', '>=', $filter->fromUtc)
                    ->where('started_at', '<', $filter->toExclusiveUtc)
                    ->when($filter->targetIds !== [], fn (Builder $query): Builder => $query->whereIn('target_id', $filter->targetIds));
            })
            ->whereIn('finding_occurrences.finding_id', $this->occurrenceFindings($filter)->select('findings.id'));
    }
}
