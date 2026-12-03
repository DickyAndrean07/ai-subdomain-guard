<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Finding;
use App\Models\FindingOccurrence;
use App\Models\Observation;
use App\Models\ReviewEvent;
use App\Models\Scan;
use App\Models\Target;
use App\Scanning\IdentityComparisonAnalyzer;
use Carbon\CarbonInterface;
use Illuminate\Contracts\View\View;

final class ScanEvidenceController extends Controller
{
    public function index(): View
    {
        $scans = Scan::query()
            ->with('target:id,host')
            ->latest('created_at')
            ->latest('id')
            ->get([
                'id', 'target_id', 'trigger', 'status', 'started_at', 'finished_at',
                'checker_version', 'failure_reason', 'created_at',
            ])
            ->map(function (Scan $scan): array {
                $target = $scan->getRelationValue('target');

                return [
                    'id' => $scan->getKey(),
                    'target_host' => $target instanceof Target ? $target->getAttribute('host') : 'Target tidak tersedia',
                    'trigger' => $scan->getAttribute('trigger'),
                    'status' => $scan->getAttribute('status'),
                    'started_at' => $this->formatTime($scan->getAttribute('started_at')),
                    'finished_at' => $this->formatTime($scan->getAttribute('finished_at')),
                    'checker_version' => $scan->getAttribute('checker_version'),
                    'failure_reason' => $scan->getAttribute('failure_reason'),
                ];
            });

        return view('scans.index', ['scans' => $scans, 'errorMessage' => null]);
    }

    public function show(Scan $scan, IdentityComparisonAnalyzer $comparisonAnalyzer): View
    {
        $scan->load('target:id,host');
        $rawObservations = Observation::query()
            ->where('scan_id', $scan->getKey())
            ->orderByRaw("case identity when 'regular_user' then 0 when 'bot_simulated' then 1 else 2 end")
            ->get([
                'id', 'scan_id', 'identity', 'requested_url', 'request_time', 'response_status',
                'duration_ms', 'html_title', 'selected_text_snippet', 'error_type',
                'is_truncated', 'analysis_status', 'analysis_reason', 'analysis_rule_version',
            ]);
        $comparison = $comparisonAnalyzer->compareObservations($rawObservations);
        $observations = $rawObservations->map(function (Observation $observation): array {
            return [
                'identity' => $observation->getAttribute('identity'),
                'requested_url' => $observation->getAttribute('requested_url'),
                'request_time' => $this->formatTime($observation->getAttribute('request_time')),
                'response_status' => $observation->getAttribute('response_status'),
                'duration_ms' => $observation->getAttribute('duration_ms'),
                'html_title' => $observation->getAttribute('html_title'),
                'selected_text_snippet' => $observation->getAttribute('selected_text_snippet'),
                'error_type' => $observation->getAttribute('error_type'),
                'is_truncated' => (bool) $observation->getAttribute('is_truncated'),
                'analysis_status' => $observation->getAttribute('analysis_status'),
                'analysis_reason' => $observation->getAttribute('analysis_reason'),
                'analysis_rule_version' => $observation->getAttribute('analysis_rule_version'),
            ];
        });
        $occurrences = FindingOccurrence::query()
            ->where('scan_id', $scan->getKey())
            ->with('finding:id,category,review_status,severity,review_version')
            ->with('finding.reviewEvents:id,finding_id,actor_identifier,from_status,to_status,note,created_at')
            ->get(['id', 'finding_id', 'evidence_snippet', 'created_at'])
            ->map(function (FindingOccurrence $occurrence): array {
                $finding = $occurrence->getRelationValue('finding');
                $reviewEvents = [];
                if ($finding instanceof Finding) {
                    foreach ($finding->getRelationValue('reviewEvents') as $event) {
                        if (! $event instanceof ReviewEvent) {
                            continue;
                        }
                        $reviewEvents[] = [
                            'actor_identifier' => $event->getAttribute('actor_identifier'),
                            'from_status' => $event->getAttribute('from_status'),
                            'to_status' => $event->getAttribute('to_status'),
                            'note' => $event->getAttribute('note'),
                            'created_at' => $this->formatTime($event->getAttribute('created_at')),
                        ];
                    }
                }

                return [
                    'finding_id' => $occurrence->getAttribute('finding_id'),
                    'category' => $finding instanceof Finding ? $finding->getAttribute('category') : null,
                    'review_status' => $finding instanceof Finding ? $finding->getAttribute('review_status') : null,
                    'severity' => $finding instanceof Finding ? $finding->getAttribute('severity') : null,
                    'review_version' => $finding instanceof Finding ? $finding->getAttribute('review_version') : null,
                    'review_events' => $reviewEvents,
                    'evidence_snippet' => $occurrence->getAttribute('evidence_snippet'),
                    'created_at' => $this->formatTime($occurrence->getAttribute('created_at')),
                ];
            });

        $target = $scan->getRelationValue('target');

        return view('scans.show', [
            'scan' => [
                'id' => $scan->getKey(),
                'target_host' => $target instanceof Target ? $target->getAttribute('host') : 'Target tidak tersedia',
                'trigger' => $scan->getAttribute('trigger'),
                'status' => $scan->getAttribute('status'),
                'started_at' => $this->formatTime($scan->getAttribute('started_at')),
                'finished_at' => $this->formatTime($scan->getAttribute('finished_at')),
                'checker_version' => $scan->getAttribute('checker_version'),
                'failure_reason' => $scan->getAttribute('failure_reason'),
            ],
            'comparison' => $comparison,
            'observations' => $observations,
            'occurrences' => $occurrences,
            'errorMessage' => null,
        ]);
    }

    private function formatTime(mixed $value): ?string
    {
        return $value instanceof CarbonInterface
            ? $value->timezone('Asia/Jakarta')->format('Y-m-d H:i:s').' WIB'
            : null;
    }
}
