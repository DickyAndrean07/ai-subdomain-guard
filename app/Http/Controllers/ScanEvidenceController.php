<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\AvailabilityCheck;
use App\Models\CertificateCheck;
use App\Models\Finding;
use App\Models\FindingOccurrence;
use App\Models\IncidentContact;
use App\Models\Observation;
use App\Models\ReviewEvent;
use App\Models\Scan;
use App\Models\Target;
use App\Network\SameHostRedirectSuggestion;
use App\Scanning\DatasetGuard;
use App\Scanning\IdentityComparisonAnalyzer;
use App\Support\WhatsAppReportLinkBuilder;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Response;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class ScanEvidenceController extends Controller
{
    /** @var list<string> */
    private const STATUSES = ['queued', 'running', 'completed', 'partial', 'failed', 'cancelled'];

    /** @var list<string> */
    private const TRIGGERS = ['manual', 'scheduled'];

    public function index(Request $request): View
    {
        $rawTargetId = $request->query('target_id');
        $targetId = is_string($rawTargetId) && ctype_digit($rawTargetId) ? (int) $rawTargetId : null;

        $rawStatus = $request->query('status');
        $status = is_string($rawStatus) && in_array($rawStatus, self::STATUSES, true) ? $rawStatus : null;

        $rawTrigger = $request->query('trigger');
        $trigger = is_string($rawTrigger) && in_array($rawTrigger, self::TRIGGERS, true) ? $rawTrigger : null;

        $fromDate = $this->parseWibDate($request->query('from'));
        $toDate = $this->parseWibDate($request->query('to'));

        $query = Scan::query()
            ->with('target:id,host')
            ->latest('created_at')
            ->latest('id');

        if ($targetId !== null) {
            $query->where('target_id', $targetId);
        }

        if ($status !== null) {
            $query->where('status', $status);
        }

        if ($trigger !== null) {
            $query->where('trigger', $trigger);
        }

        if ($fromDate !== null) {
            $fromUtc = $fromDate->startOfDay()->utc();
            $query->where(function (Builder $builder) use ($fromUtc): void {
                $builder->where(function (Builder $started) use ($fromUtc): void {
                    $started->whereNotNull('started_at')->where('started_at', '>=', $fromUtc);
                })->orWhere(function (Builder $created) use ($fromUtc): void {
                    $created->whereNull('started_at')->where('created_at', '>=', $fromUtc);
                });
            });
        }

        if ($toDate !== null) {
            $toExclusiveUtc = $toDate->addDay()->startOfDay()->utc();
            $query->where(function (Builder $builder) use ($toExclusiveUtc): void {
                $builder->where(function (Builder $started) use ($toExclusiveUtc): void {
                    $started->whereNotNull('started_at')->where('started_at', '<', $toExclusiveUtc);
                })->orWhere(function (Builder $created) use ($toExclusiveUtc): void {
                    $created->whereNull('started_at')->where('created_at', '<', $toExclusiveUtc);
                });
            });
        }

        $scans = $query
            ->paginate(15, [
                'id', 'target_id', 'trigger', 'status', 'started_at', 'finished_at',
                'checker_version', 'failure_reason', 'configuration', 'created_at',
            ])
            ->withQueryString()
            ->through(function (Scan $scan): array {
                $target = $scan->getRelationValue('target');
                $targetHost = $target instanceof Target ? (string) $target->getAttribute('host') : 'Target tidak tersedia';
                $snapshotPath = $this->resolveSnapshotPath($scan, null);

                return [
                    'id' => $scan->getKey(),
                    'target_host' => $targetHost,
                    'target_path' => $snapshotPath,
                    'trigger' => $scan->getAttribute('trigger'),
                    'status' => $scan->getAttribute('status'),
                    'started_at' => $this->formatTime($scan->getAttribute('started_at')),
                    'finished_at' => $this->formatTime($scan->getAttribute('finished_at')),
                    'checker_version' => $scan->getAttribute('checker_version'),
                    'failure_reason' => $scan->getAttribute('failure_reason'),
                ];
            });

        $targets = Target::query()
            ->orderBy('host')
            ->get(['id', 'host'])
            ->map(static fn (Target $target): array => [
                'id' => $target->getKey(),
                'host' => $target->getAttribute('host'),
            ]);

        $filters = [
            'target_id' => $targetId,
            'status' => $status,
            'trigger' => $trigger,
            'from' => $fromDate?->format('Y-m-d'),
            'to' => $toDate?->format('Y-m-d'),
        ];

        $hasActiveFilters = $targetId !== null
            || $status !== null
            || $trigger !== null
            || $fromDate !== null
            || $toDate !== null;

        $reportShortcutParams = [];
        $reportDateRangeExceeded = false;
        if ($fromDate !== null && $toDate !== null) {
            if ($toDate->gte($fromDate) && $fromDate->diffInDays($toDate) < (int) config('reports.limits.days', 31)) {
                $reportShortcutParams['period'] = 'custom';
                $reportShortcutParams['from'] = $fromDate->format('Y-m-d');
                $reportShortcutParams['to'] = $toDate->format('Y-m-d');
            } else {
                $reportDateRangeExceeded = true;
            }
        } elseif ($fromDate !== null) {
            $reportShortcutParams['period'] = 'custom';
            $reportShortcutParams['from'] = $fromDate->format('Y-m-d');
            $reportShortcutParams['to'] = $fromDate->format('Y-m-d');
        } elseif ($toDate !== null) {
            $reportShortcutParams['period'] = 'custom';
            $reportShortcutParams['from'] = $toDate->format('Y-m-d');
            $reportShortcutParams['to'] = $toDate->format('Y-m-d');
        }
        if ($targetId !== null) {
            $reportShortcutParams['target_id'] = $targetId;
        }

        $reportUnsupportedFilters = [];
        if ($status !== null) {
            $reportUnsupportedFilters[] = 'status lifecycle ('.$status.')';
        }
        if ($trigger !== null) {
            $reportUnsupportedFilters[] = 'pemicu ('.$trigger.')';
        }
        if ($reportDateRangeExceeded) {
            $reportUnsupportedFilters[] = 'rentang tanggal (> 31 hari atau terbalik; sesuaikan di Laporan)';
        }

        return view('scans.index', [
            'scans' => $scans,
            'targets' => $targets,
            'filters' => $filters,
            'statuses' => self::STATUSES,
            'triggers' => self::TRIGGERS,
            'hasActiveFilters' => $hasActiveFilters,
            'reportShortcutUrl' => route('reports.index', $reportShortcutParams),
            'reportUnsupportedFilters' => $reportUnsupportedFilters,
            'errorMessage' => null,
        ]);
    }

    public function show(Scan $scan, IdentityComparisonAnalyzer $comparisonAnalyzer): View
    {
        return view('scans.show', $this->buildShowData($scan, $comparisonAnalyzer));
    }

    public function pdf(
        Scan $scan,
        IdentityComparisonAnalyzer $comparisonAnalyzer,
        DatasetGuard $datasetGuard,
    ): StreamedResponse {
        $data = $this->buildShowData($scan, $comparisonAnalyzer);
        $data['isPublicDataset'] = $datasetGuard->diagnose('public') === null;
        $data['printedAt'] = now()->utc();

        $hostSlug = Str::slug((string) $data['scan']['target_host']) ?: 'target';
        $filename = sprintf('bukti-scan-%d-%s.pdf', (int) $data['scan']['id'], $hostSlug);

        return Response::streamDownload(function () use ($data): void {
            echo Pdf::loadView('scans.pdf', $data)->setPaper('a4', 'portrait')->output();
        }, $filename, [
            'Content-Type' => 'application/pdf',
            'Cache-Control' => 'private, no-store',
            'Pragma' => 'no-cache',
        ]);
    }

    /** @return array<string, mixed> */
    private function buildShowData(Scan $scan, IdentityComparisonAnalyzer $comparisonAnalyzer): array
    {
        $scan->load('target:id,host,path,label,version');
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
        $targetHost = $target instanceof Target ? (string) $target->getAttribute('host') : 'Target tidak tersedia';
        $firstObsUrl = $rawObservations->first()?->getAttribute('requested_url');
        $snapshotPath = $this->resolveSnapshotPath($scan, is_string($firstObsUrl) ? $firstObsUrl : null);
        $snapshotUrl = $this->resolveSnapshotUrl($scan, $target instanceof Target ? $targetHost : null, $snapshotPath, is_string($firstObsUrl) ? $firstObsUrl : null);
        $redirectSuggestion = $target instanceof Target
            ? (new SameHostRedirectSuggestion)->suggest($target, $scan)
            : null;

        $linkedAvailability = $this->resolveLinkedAvailability($scan);
        $linkedCertificate = $this->resolveLinkedCertificate($scan);
        $config = is_array($scan->configuration) ? $scan->configuration : [];
        $isUnifiedScan = ($config['unified_mode'] ?? false) === true
            || is_string($config['unified_run_id'] ?? null)
            || $linkedAvailability !== null
            || $linkedCertificate !== null;

        $analysisStatuses = $rawObservations
            ->pluck('analysis_status')
            ->filter(static fn (mixed $v): bool => is_string($v) && $v !== '')
            ->values()
            ->all();

        $judolSummaryLabel = match (true) {
            in_array((string) $scan->getAttribute('status'), ['queued', 'running'], true) => 'Menunggu hasil analisis',
            in_array('suspicious_content', $analysisStatuses, true) || $occurrences->isNotEmpty() => 'Terdapat indikasi mencurigakan (perlu tinjauan)',
            in_array('no_signal', $analysisStatuses, true) && ! in_array('inconclusive', $analysisStatuses, true) => 'Tidak ada indikasi judol pada halaman ini (bukan klaim aman untuk halaman lain yang tidak diperiksa)',
            in_array('inconclusive', $analysisStatuses, true) => 'Belum pasti (inconclusive)',
            default => 'Tidak ada hasil analisis konten',
        };

        $contacts = IncidentContact::indexedByType();
        $waBuilder = new WhatsAppReportLinkBuilder;
        $contactDefs = IncidentContact::definitions();
        $firstLinkedFinding = FindingOccurrence::query()
            ->where('scan_id', $scan->getKey())
            ->with('finding')
            ->first()?->finding;

        $waReports = [
            'judol' => [
                'show' => $firstLinkedFinding instanceof Finding,
                'url' => ($firstLinkedFinding instanceof Finding && $target instanceof Target)
                    ? $waBuilder->forJudol($contacts[IncidentContact::TYPE_JUDOL] ?? null, $target, $firstLinkedFinding, (int) $scan->getKey())
                    : null,
                'division' => ($contacts[IncidentContact::TYPE_JUDOL] ?? null)?->displayDivision() ?? $contactDefs[IncidentContact::TYPE_JUDOL]['default_division'],
            ],
            'availability' => [
                'show' => $linkedAvailability instanceof AvailabilityCheck
                    && in_array($linkedAvailability->classification, ['unreachable_from_probe', 'responding_with_error'], true),
                'url' => ($linkedAvailability instanceof AvailabilityCheck
                    && in_array($linkedAvailability->classification, ['unreachable_from_probe', 'responding_with_error'], true)
                    && $target instanceof Target)
                    ? $waBuilder->forAvailability($contacts[IncidentContact::TYPE_AVAILABILITY] ?? null, $target, $linkedAvailability)
                    : null,
                'division' => ($contacts[IncidentContact::TYPE_AVAILABILITY] ?? null)?->displayDivision() ?? $contactDefs[IncidentContact::TYPE_AVAILABILITY]['default_division'],
            ],
            'certificate' => [
                'show' => $linkedCertificate instanceof CertificateCheck
                    && in_array($linkedCertificate->classification, ['expiring_soon', 'invalid'], true),
                'url' => ($linkedCertificate instanceof CertificateCheck
                    && in_array($linkedCertificate->classification, ['expiring_soon', 'invalid'], true)
                    && $target instanceof Target)
                    ? $waBuilder->forCertificate($contacts[IncidentContact::TYPE_CERTIFICATE] ?? null, $target, $linkedCertificate)
                    : null,
                'division' => ($contacts[IncidentContact::TYPE_CERTIFICATE] ?? null)?->displayDivision() ?? $contactDefs[IncidentContact::TYPE_CERTIFICATE]['default_division'],
            ],
        ];

        return [
            'scan' => [
                'id' => $scan->getKey(),
                'target_id' => $target instanceof Target ? $target->getKey() : null,
                'target_version' => $target instanceof Target ? (int) $target->getAttribute('version') : null,
                'target_host' => $targetHost,
                'target_label' => $target instanceof Target ? $target->displayName() : $targetHost,
                'target_path' => $snapshotPath,
                'target_url' => $snapshotUrl,
                'trigger' => $scan->getAttribute('trigger'),
                'status' => $scan->getAttribute('status'),
                'started_at' => $this->formatTime($scan->getAttribute('started_at')),
                'finished_at' => $this->formatTime($scan->getAttribute('finished_at')),
                'checker_version' => $scan->getAttribute('checker_version'),
                'failure_reason' => $scan->getAttribute('failure_reason'),
            ],
            'isUnifiedScan' => $isUnifiedScan,
            'judolSummaryLabel' => $judolSummaryLabel,
            'linkedAvailability' => $linkedAvailability,
            'linkedCertificate' => $linkedCertificate,
            'waReports' => $waReports,
            'redirectSuggestion' => $redirectSuggestion,
            'comparison' => $comparison,
            'observations' => $observations,
            'occurrences' => $occurrences,
            'errorMessage' => null,
        ];
    }

    /**
     * Resolve linked B03 availability check strictly by saved scan_id or availability_check_id (never by timestamp).
     */
    private function resolveLinkedAvailability(Scan $scan): ?AvailabilityCheck
    {
        if (! Schema::hasTable('availability_checks') || ! Schema::hasColumn('availability_checks', 'scan_id')) {
            return null;
        }

        $byScan = AvailabilityCheck::query()
            ->where('scan_id', $scan->getKey())
            ->where('target_id', $scan->target_id)
            ->latest('id')
            ->first();

        if ($byScan instanceof AvailabilityCheck) {
            return $byScan;
        }

        $config = $scan->configuration;
        $availId = is_array($config) && is_int($config['availability_check_id'] ?? null)
            ? $config['availability_check_id']
            : null;

        if ($availId === null) {
            return null;
        }

        return AvailabilityCheck::query()
            ->whereKey($availId)
            ->where('target_id', $scan->target_id)
            ->first();
    }

    /**
     * Resolve linked B04 certificate check strictly by saved certificate_check_id, unified_run_id, or scan_id (never by timestamp).
     */
    private function resolveLinkedCertificate(Scan $scan): ?CertificateCheck
    {
        if (! Schema::hasTable('certificate_checks') || ! Schema::hasColumn('certificate_checks', 'unified_run_id')) {
            return null;
        }

        $config = is_array($scan->configuration) ? $scan->configuration : [];

        $certId = is_int($config['certificate_check_id'] ?? null) ? $config['certificate_check_id'] : null;
        if ($certId !== null) {
            $byId = CertificateCheck::query()
                ->whereKey($certId)
                ->where('target_id', $scan->target_id)
                ->first();
            if ($byId instanceof CertificateCheck) {
                return $byId;
            }
        }

        $unifiedRunId = is_string($config['unified_run_id'] ?? null) && $config['unified_run_id'] !== ''
            ? $config['unified_run_id']
            : null;
        if ($unifiedRunId !== null) {
            $byRun = CertificateCheck::query()
                ->where('unified_run_id', $unifiedRunId)
                ->where('target_id', $scan->target_id)
                ->latest('id')
                ->first();
            if ($byRun instanceof CertificateCheck) {
                return $byRun;
            }
        }

        return CertificateCheck::query()
            ->where('scan_id', $scan->getKey())
            ->where('target_id', $scan->target_id)
            ->latest('id')
            ->first();
    }

    private function resolveSnapshotPath(Scan $scan, ?string $firstObservationUrl): string
    {
        $config = $scan->configuration;
        if (is_array($config) && is_string($config['target_path'] ?? null) && $config['target_path'] !== '') {
            return $config['target_path'];
        }

        if ($firstObservationUrl !== null && $firstObservationUrl !== '') {
            $parsedPath = parse_url($firstObservationUrl, PHP_URL_PATH);
            if (is_string($parsedPath) && $parsedPath !== '') {
                return $parsedPath;
            }
        }

        return '/';
    }

    private function resolveSnapshotUrl(Scan $scan, ?string $targetHost, string $snapshotPath, ?string $firstObservationUrl): ?string
    {
        $config = $scan->configuration;
        if (is_array($config) && is_string($config['target_url'] ?? null) && $config['target_url'] !== '') {
            return $config['target_url'];
        }

        if ($firstObservationUrl !== null && $firstObservationUrl !== '') {
            return $firstObservationUrl;
        }

        if ($targetHost !== null && is_array($config) && ($config['mode'] ?? null) === 'public') {
            return 'https://'.$targetHost.$snapshotPath;
        }

        return null;
    }

    private function formatTime(mixed $value): ?string
    {
        return $value instanceof CarbonInterface
            ? $value->timezone('Asia/Jakarta')->format('Y-m-d H:i:s').' WIB'
            : null;
    }

    private function parseWibDate(mixed $value): ?CarbonImmutable
    {
        if (! is_string($value) || preg_match('/\A\d{4}-\d{2}-\d{2}\z/', $value) !== 1) {
            return null;
        }

        $parsed = CarbonImmutable::createFromFormat('!Y-m-d', $value, 'Asia/Jakarta');

        return $parsed instanceof CarbonImmutable && $parsed->format('Y-m-d') === $value ? $parsed : null;
    }
}
