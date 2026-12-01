<?php

namespace App\Reports;

use App\Models\Finding;
use App\Models\FindingOccurrence;
use App\Models\Scan;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

final class ScanReportQuery
{
    /**
     * @return array{filters: array<string, mixed>, metrics: array<string, int>, findings: Collection<int, Finding>, occurrences: Collection<int, FindingOccurrence>, evidence: Collection<int, FindingOccurrence>}
     */
    public function dataset(ReportFilter $filter): array
    {
        $scans = $this->scans($filter);
        $findings = $this->findings($filter);
        $occurrences = $this->occurrences($filter, $findings);

        $occurrenceRows = $this->occurrenceRows($occurrences);

        return [
            'filters' => [
                'from' => $filter->fromLocal,
                'to' => $filter->toLocal,
                'timezone' => ReportFilter::TIMEZONE,
                'target_ids' => $filter->targetIds,
                'category' => $filter->category,
                'review_status' => $filter->reviewStatus,
            ],
            'metrics' => [
                'scans' => (clone $scans)->count(),
                'matching_scans' => (clone $occurrences)->distinct('scan_id')->count('scan_id'),
                'new_findings' => (clone $findings)->distinct('findings.id')->count('findings.id'),
                'occurrences' => (clone $occurrences)->count(),
                'evidence' => (clone $occurrences)->whereNotNull('finding_occurrences.observation_id')->count(),
            ],
            'findings' => (clone $findings)->select([
                'findings.id', 'findings.target_id', 'findings.category', 'findings.severity',
                'findings.review_status', 'findings.first_seen_at', 'findings.last_seen_at',
            ])->with('target:id,host')->orderBy('findings.id')->get(),
            'occurrences' => $occurrenceRows,
            'evidence' => $occurrenceRows->filter(static fn (FindingOccurrence $occurrence): bool => $occurrence->observation !== null)->values(),
        ];
    }

    /**
     * @param  Builder<FindingOccurrence>  $occurrences
     * @return Collection<int, FindingOccurrence>
     */
    private function occurrenceRows(Builder $occurrences): Collection
    {
        return (clone $occurrences)->select([
            'finding_occurrences.id', 'finding_occurrences.finding_id', 'finding_occurrences.scan_id',
            'finding_occurrences.observation_id', 'finding_occurrences.evidence_snippet',
        ])->with([
            'finding:id,target_id,category,severity,review_status',
            'scan:id,target_id,started_at,status,trigger',
            'observation:id,scan_id,identity,html_title,selected_text_snippet,analysis_status,analysis_reason',
        ])->orderBy('finding_occurrences.id')->get();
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
    private function findings(ReportFilter $filter): Builder
    {
        return Finding::query()
            ->where('findings.first_seen_at', '>=', $filter->fromUtc)
            ->where('findings.first_seen_at', '<', $filter->toExclusiveUtc)
            ->when($filter->targetIds !== [], fn (Builder $query): Builder => $query->whereIn('findings.target_id', $filter->targetIds))
            ->when($filter->category, fn (Builder $query, string $category): Builder => $query->where('findings.category', $category))
            ->when($filter->reviewStatus, fn (Builder $query, string $status): Builder => $query->where('findings.review_status', $status));
    }

    /**
     * @param  Builder<Finding>  $findings
     * @return Builder<FindingOccurrence>
     */
    private function occurrences(ReportFilter $filter, Builder $findings): Builder
    {
        return FindingOccurrence::query()
            ->whereHas('scan', function (Builder $scan) use ($filter): void {
                $scan->where('started_at', '>=', $filter->fromUtc)
                    ->where('started_at', '<', $filter->toExclusiveUtc);
            })
            ->whereIn('finding_occurrences.finding_id', (clone $findings)->select('findings.id'));
    }
}
