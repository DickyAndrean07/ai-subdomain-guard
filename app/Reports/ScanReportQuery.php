<?php

namespace App\Reports;

use App\Models\Finding;
use App\Models\FindingOccurrence;
use App\Models\Scan;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

final class ScanReportQuery
{
    /** @return array{filters: array<string, mixed>, metrics: array<string, int>, scan_lifecycle: array<int, array{status: string, trigger: string, count: int}>, review_statuses: array<int, array{status: string, count: int}>} */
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
        ];
    }

    /**
     * @param  array{filters: array<string, mixed>, metrics: array<string, int>, scan_lifecycle: array<int, array{status: string, trigger: string, count: int}>, review_statuses: array<int, array{status: string, count: int}>}|null  $summary
     * @return array{filters: array<string, mixed>, metrics: array<string, int>, scan_lifecycle: array<int, array{status: string, trigger: string, count: int}>, review_statuses: array<int, array{status: string, count: int}>, findings: Collection<int, Finding>, occurrences: Collection<int, FindingOccurrence>, evidence: Collection<int, FindingOccurrence>}
     */
    public function dataset(ReportFilter $filter, ?array $summary = null): array
    {
        $summary ??= $this->summary($filter);
        $findings = $this->newFindings($filter)->select([
            'findings.id', 'findings.target_id', 'findings.category', 'findings.severity',
            'findings.review_status', 'findings.first_seen_at', 'findings.last_seen_at',
        ])->with('target:id,host')->orderBy('findings.id')->get();
        $evidence = $this->evidence($filter)->select([
            'finding_occurrences.id', 'finding_occurrences.finding_id', 'finding_occurrences.scan_id',
            'finding_occurrences.observation_id', 'finding_occurrences.evidence_snippet',
        ])->with([
            'finding:id,target_id,category,severity,review_status',
            'scan:id,target_id,started_at,status,trigger',
            'observation:id,scan_id,identity,html_title,selected_text_snippet,analysis_status,analysis_reason',
        ])->orderBy('finding_occurrences.id')->get();

        return [
            ...$summary,
            'findings' => $findings,
            'occurrences' => $evidence,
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

    /** @return Builder<FindingOccurrence> */
    private function evidence(ReportFilter $filter): Builder
    {
        return $this->occurrences($filter)->whereNotNull('finding_occurrences.observation_id');
    }
}
