<?php

namespace App\Reports;

use App\Models\AvailabilityCheck;
use App\Models\CertificateCheck;
use App\Models\Finding;
use App\Models\FindingOccurrence;
use App\Models\Scan;
use App\Scanning\DatasetGuard;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Schema;

final class ScanReportQuery
{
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
     *     }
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

        return [
            'dataset_mode' => app(DatasetGuard::class)->diagnose('public') === null ? 'public' : 'fixture',
            'filters' => $this->filters($filter),
            'metrics' => [
                'scans' => (clone $scans)->count(),
                'matching_scans' => (clone $occurrences)->distinct('scan_id')->count('scan_id'),
                'new_findings' => (clone $newFindings)->distinct('findings.id')->count('findings.id'),
                'occurrences' => (clone $occurrences)->count(),
                'evidence' => (clone $occurrences)->whereNotNull('finding_occurrences.observation_id')->count(),
            ],
            'scan_lifecycle' => $scanLifecycle,
            'review_statuses' => $reviewStatuses,
            'health_summary' => [
                'availability' => $this->availabilitySummary($filter),
                'certificate' => $this->certificateSummary($filter),
            ],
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
     *     }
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
     *     findings: Collection<int, Finding>,
     *     occurrences: Collection<int, FindingOccurrence>,
     *     evidence: Collection<int, FindingOccurrence>
     * }
     */
    public function dataset(ReportFilter $filter, ?array $summary = null): array
    {
        $summary ??= $this->summary($filter);
        $findings = $this->newFindings($filter)->select([
            'findings.id', 'findings.target_id', 'findings.category', 'findings.severity',
            'findings.review_status', 'findings.first_seen_at', 'findings.last_seen_at',
        ])->with('target:id,host')->orderBy('findings.id')->get();
        $occurrences = $this->occurrences($filter)->select([
            'finding_occurrences.id', 'finding_occurrences.finding_id', 'finding_occurrences.scan_id',
            'finding_occurrences.observation_id', 'finding_occurrences.evidence_snippet',
        ])->with([
            'finding:id,target_id,category,severity,review_status',
            'scan:id,target_id,started_at,status,trigger',
            'observation:id,scan_id,identity,html_title,selected_text_snippet,analysis_status,analysis_reason',
        ])->orderBy('finding_occurrences.id')->get();
        $evidence = $occurrences->filter(static fn (FindingOccurrence $occurrence): bool => $occurrence->observation !== null)->values();

        return [
            ...$summary,
            'findings' => $findings,
            'occurrences' => $occurrences,
            'evidence' => $evidence,
        ];
    }

    /** @return LengthAwarePaginator<int, Finding> */
    public function paginateFindings(ReportFilter $filter, int $perPage = 50, int $page = 1): LengthAwarePaginator
    {
        return $this->newFindings($filter)->select([
            'findings.id', 'findings.target_id', 'findings.category', 'findings.severity',
            'findings.review_status', 'findings.first_seen_at', 'findings.last_seen_at',
        ])->with('target:id,host')->orderBy('findings.id')->paginate($perPage, ['*'], 'findings_page', $page);
    }

    /** @return LengthAwarePaginator<int, FindingOccurrence> */
    public function paginateOccurrences(ReportFilter $filter, int $perPage = 100, int $page = 1): LengthAwarePaginator
    {
        return $this->occurrences($filter)->select([
            'finding_occurrences.id', 'finding_occurrences.finding_id', 'finding_occurrences.scan_id',
            'finding_occurrences.observation_id', 'finding_occurrences.evidence_snippet',
        ])->with('observation:id,scan_id,identity,selected_text_snippet')->orderBy('finding_occurrences.id')
            ->paginate($perPage, ['*'], 'occurrences_page', $page);
    }

    /**
     * @return array{total: int, by_classification: array<int, array{classification: string, label: string, count: int}>}
     */
    private function availabilitySummary(ReportFilter $filter): array
    {
        if (! Schema::hasTable('availability_checks')) {
            return ['total' => 0, 'by_classification' => []];
        }

        $rows = AvailabilityCheck::query()
            ->whereIn('status', ['completed', 'failed'])
            ->whereRaw('COALESCE(finished_at, created_at) >= ?', [$filter->fromUtc->format('Y-m-d H:i:s')])
            ->whereRaw('COALESCE(finished_at, created_at) < ?', [$filter->toExclusiveUtc->format('Y-m-d H:i:s')])
            ->when($filter->targetIds !== [], fn (Builder $query): Builder => $query->whereIn('target_id', $filter->targetIds))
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
                'label' => match ($cls) {
                    'responding' => 'Merespons',
                    'responding_with_error' => 'Merespons tetapi error / akses dibatasi',
                    'unreachable_from_probe' => 'Tidak dapat diakses dari titik pemeriksaan',
                    default => 'Belum pasti',
                },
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

        $rows = CertificateCheck::query()
            ->whereIn('status', ['completed', 'failed'])
            ->whereRaw('COALESCE(checked_at, finished_at, created_at) >= ?', [$filter->fromUtc->format('Y-m-d H:i:s')])
            ->whereRaw('COALESCE(checked_at, finished_at, created_at) < ?', [$filter->toExclusiveUtc->format('Y-m-d H:i:s')])
            ->when($filter->targetIds !== [], fn (Builder $query): Builder => $query->whereIn('target_id', $filter->targetIds))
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
                'label' => match ($cls) {
                    'valid' => 'Valid',
                    'expiring_soon' => 'Mendekati kedaluwarsa',
                    'invalid' => 'Tidak valid',
                    default => 'Belum pasti',
                },
                'count' => $count,
            ];
        }

        return ['total' => $total, 'by_classification' => $byClassification];
    }

    /** @return array<string, mixed> */
    private function filters(ReportFilter $filter): array
    {
        return [
            'from' => $filter->fromLocal,
            'to' => $filter->toLocal,
            'timezone' => ReportFilter::TIMEZONE,
            'target_ids' => $filter->targetIds,
            'category' => $filter->category,
            'review_status' => $filter->reviewStatus,
        ];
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
