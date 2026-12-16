<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\AttentionMute;
use App\Models\AvailabilityCheck;
use App\Models\CertificateCheck;
use App\Models\Finding;
use App\Models\IncidentContact;
use App\Models\Scan;
use App\Models\Target;
use App\Network\SameHostRedirectSuggestion;
use App\Scanning\DatasetGuard;
use App\Support\ServiceCategory;
use App\Support\WhatsAppReportLinkBuilder;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\View\View;

final class DashboardController extends Controller
{
    public function __invoke(): View
    {
        $day = now('Asia/Jakarta')->startOfDay()->toImmutable();
        $todayCounts = Scan::query()->where('started_at', '>=', $day->utc())
            ->where('started_at', '<', $day->addDay()->utc())
            ->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status');

        $totalScans = Scan::count();
        $completedScans = Scan::query()->where('status', 'completed')->count();

        $targetCount = Target::count();
        $rawCategoryCounts = Target::query()
            ->selectRaw('service_category, count(*) as total')
            ->groupBy('service_category')
            ->get();

        $countsByKey = [];
        $uncategorizedCount = 0;
        foreach ($rawCategoryCounts as $row) {
            $rawKey = $row->getAttribute('service_category');
            $total = (int) $row->getAttribute('total');
            if (is_string($rawKey) && ServiceCategory::find($rawKey) !== null) {
                $countsByKey[$rawKey] = ($countsByKey[$rawKey] ?? 0) + $total;
            } else {
                $uncategorizedCount += $total;
            }
        }

        $activeCategories = [];
        $emptyCategories = [];
        foreach (ServiceCategory::all() as $cat) {
            $count = $countsByKey[$cat['key']] ?? 0;
            $exactPercent = $targetCount > 0 ? ($count / $targetCount) * 100.0 : 0.0;
            $item = [
                'key' => $cat['key'],
                'label' => $cat['label'],
                'color' => $cat['color'],
                'count' => $count,
                'percent' => (int) round($exactPercent),
                'exact_percent' => $exactPercent,
            ];
            if ($count > 0) {
                $activeCategories[] = $item;
            } else {
                $emptyCategories[] = $item;
            }
        }

        usort($activeCategories, static function (array $a, array $b): int {
            return $b['count'] <=> $a['count'] ?: strcmp($a['label'], $b['label']);
        });

        if ($uncategorizedCount > 0) {
            $exactPercent = $targetCount > 0 ? ($uncategorizedCount / $targetCount) * 100.0 : 0.0;
            $activeCategories[] = [
                'key' => ServiceCategory::UNCATEGORIZED_KEY,
                'label' => ServiceCategory::UNCATEGORIZED_LABEL,
                'color' => ServiceCategory::UNCATEGORIZED_COLOR,
                'count' => $uncategorizedCount,
                'percent' => (int) round($exactPercent),
                'exact_percent' => $exactPercent,
            ];
        }

        $categoryBreakdown = [...$activeCategories, ...$emptyCategories];
        $categoryBarSegments = $activeCategories;

        $hasAvailabilityTable = Schema::hasTable('availability_checks');
        $hasCertificateTable = Schema::hasTable('certificate_checks');
        $eagerRelations = ['latestEvaluatedScan.observations:id,scan_id,identity,analysis_status'];
        if ($hasAvailabilityTable) {
            $eagerRelations[] = 'latestAvailabilityCheck';
        }
        if ($hasCertificateTable) {
            $eagerRelations[] = 'latestCertificateCheck';
        }

        $targets = Target::with($eagerRelations)
            ->orderByDesc('is_active')
            ->orderBy('host')
            ->limit(50)
            ->get();

        $targetHoverSummaries = [];
        foreach ($targets as $target) {
            $targetHoverSummaries[$target->id] = $this->buildTargetHoverSummary(
                $target,
                $hasAvailabilityTable,
                $hasCertificateTable,
            );
        }

        $reviewCount = Finding::needsReview()->count();
        $findings = Finding::needsReview()->with(['target', 'latestOccurrence'])
            ->orderByDesc('last_seen_at')->orderByDesc('id')->limit(6)->get();

        $contacts = IncidentContact::indexedByType();
        $waBuilder = new WhatsAppReportLinkBuilder;
        $attentionItems = $this->buildAttentionItems(
            $findings,
            $targets,
            $hasAvailabilityTable,
            $hasCertificateTable,
            $contacts,
            $waBuilder,
        );
        $manualContentCount = count(array_filter(
            $attentionItems,
            static fn (array $i): bool => $i['type'] === 'judol' && $i['badge'] === 'Konten'
        ));
        $attentionCounts = [
            'judol' => $reviewCount + $manualContentCount,
            'availability' => count(array_filter($attentionItems, static fn (array $i): bool => $i['type'] === 'availability')),
            'certificate' => count(array_filter($attentionItems, static fn (array $i): bool => $i['type'] === 'certificate')),
        ];
        $attentionCount = $attentionCounts['judol'] + $attentionCounts['availability'] + $attentionCounts['certificate'];

        return view('dashboard', [
            'isPublicDataset' => app(DatasetGuard::class)->diagnose('public') === null,
            'day' => $day,
            'todayCounts' => $todayCounts,
            'totalScans' => $totalScans,
            'completedScans' => $completedScans,
            'reviewCount' => $reviewCount,
            'findings' => $findings,
            'attentionItems' => $attentionItems,
            'attentionCount' => $attentionCount,
            'attentionCounts' => $attentionCounts,
            'activeCount' => Target::active()->count(),
            'targetCount' => $targetCount,
            'categoryBreakdown' => $categoryBreakdown,
            'categoryBarSegments' => $categoryBarSegments,
            'targets' => $targets,
            'targetHoverSummaries' => $targetHoverSummaries,
        ]);
    }

    /**
     * @param  Collection<int, Finding>  $findings
     * @param  Collection<int, Target>  $targets
     * @param  array<string, IncidentContact|null>  $contacts
     * @return list<array{
     *     type: string,
     *     badge: string,
     *     badge_class: string,
     *     host: string,
     *     summary: string,
     *     time_wib: string,
     *     detail_url: string|null,
     *     detail_label: string,
     *     wa_url: string|null,
     *     wa_division: string,
     *     can_report_wa: bool,
     *     redirect_action: array{url: string, version: int, scan_id: int, path: string, label: string}|null,
     *     mute_action: array{target_id: int, incident_type: string, condition_key: string}|null
     * }>
     */
    private function buildAttentionItems(
        Collection $findings,
        Collection $targets,
        bool $hasAvailabilityTable,
        bool $hasCertificateTable,
        array $contacts,
        WhatsAppReportLinkBuilder $waBuilder,
    ): array {
        $items = [];
        $mutedMap = AttentionMute::activeLookupMap();
        $judolContact = $contacts[IncidentContact::TYPE_JUDOL] ?? null;
        $availContact = $contacts[IncidentContact::TYPE_AVAILABILITY] ?? null;
        $certContact = $contacts[IncidentContact::TYPE_CERTIFICATE] ?? null;
        $defs = IncidentContact::definitions();

        $targetsWithJudolFinding = [];
        foreach ($findings as $finding) {
            $target = $finding->target;
            if (! $target instanceof Target) {
                continue;
            }
            $targetsWithJudolFinding[(int) $target->id] = true;
            $scanId = $finding->latestOccurrence?->scan_id;
            $items[] = [
                'type' => 'judol',
                'badge' => 'Judol',
                'badge_class' => 'is-judol',
                'host' => $target->host,
                'summary' => Str::limit($finding->latestOccurrence?->evidence_snippet ?: $finding->category, 120),
                'time_wib' => $finding->last_seen_at !== null
                    ? $finding->last_seen_at->copy()->timezone('Asia/Jakarta')->format('d/m/Y H.i').' WIB'
                    : '-',
                'detail_url' => $scanId !== null ? route('scans.show', $scanId) : route('targets.show', $target),
                'detail_label' => $scanId !== null ? 'Buka bukti →' : 'Detail target →',
                'wa_url' => $waBuilder->forJudol($judolContact, $target, $finding, $scanId),
                'wa_division' => $judolContact?->displayDivision() ?? $defs[IncidentContact::TYPE_JUDOL]['default_division'],
                'can_report_wa' => true,
                'redirect_action' => null,
                'mute_action' => null,
            ];
        }

        $inconclusiveAvailabilityTargets = [];
        if ($hasAvailabilityTable) {
            foreach ($targets as $target) {
                if (! $target->is_active) {
                    continue;
                }
                $avail = $target->latestAvailabilityCheck;
                if (! $avail instanceof AvailabilityCheck) {
                    continue;
                }
                if (! in_array($avail->classification, ['unreachable_from_probe', 'responding_with_error', 'inconclusive'], true)) {
                    continue;
                }
                $availCondKey = AttentionMute::conditionKeyForAvailability($avail->target_path, (string) $avail->classification);
                if (isset($mutedMap[$target->id.'|'.IncidentContact::TYPE_AVAILABILITY.'|'.$availCondKey])) {
                    continue;
                }
                $isInconclusive = $avail->classification === 'inconclusive';
                if ($isInconclusive) {
                    $inconclusiveAvailabilityTargets[(int) $target->id] = true;
                }
                $detail = $isInconclusive
                    ? 'Belum pasti (perlu cek manual) · gagal DNS/koneksi sebelum konfirmasi'
                    : ($avail->http_status !== null
                        ? $avail->classificationLabel().' (HTTP '.$avail->http_status.')'
                        : $avail->classificationLabel().($avail->error_type ? ' · '.$avail->error_type : ''));
                $when = $avail->finished_at ?? $avail->started_at;
                $items[] = [
                    'type' => 'availability',
                    'badge' => 'Akses',
                    'badge_class' => 'is-availability',
                    'host' => $target->host,
                    'summary' => Str::limit($detail, 120),
                    'time_wib' => $when !== null ? $when->copy()->timezone('Asia/Jakarta')->format('d/m/Y H.i').' WIB' : '-',
                    'detail_url' => route('targets.show', $target),
                    'detail_label' => 'Detail target →',
                    'wa_url' => $isInconclusive ? null : $waBuilder->forAvailability($availContact, $target, $avail),
                    'wa_division' => $availContact?->displayDivision() ?? $defs[IncidentContact::TYPE_AVAILABILITY]['default_division'],
                    'can_report_wa' => ! $isInconclusive,
                    'redirect_action' => null,
                    'mute_action' => [
                        'target_id' => $target->id,
                        'incident_type' => IncidentContact::TYPE_AVAILABILITY,
                        'condition_key' => $availCondKey,
                    ],
                ];
            }
        }

        if ($hasCertificateTable) {
            foreach ($targets as $target) {
                if (! $target->is_active) {
                    continue;
                }
                $cert = $target->latestCertificateCheck;
                if (! $cert instanceof CertificateCheck) {
                    continue;
                }
                if (! in_array($cert->classification, ['expiring_soon', 'invalid', 'inconclusive'], true)) {
                    continue;
                }
                $certCondKey = AttentionMute::conditionKeyForCertificate((string) $cert->classification);
                if (isset($mutedMap[$target->id.'|'.IncidentContact::TYPE_CERTIFICATE.'|'.$certCondKey])) {
                    continue;
                }
                $isInconclusive = $cert->classification === 'inconclusive';
                if ($isInconclusive && isset($inconclusiveAvailabilityTargets[(int) $target->id])) {
                    continue;
                }
                $detail = $isInconclusive
                    ? 'Belum pasti (perlu cek manual) · handshake SSL/TLS tidak selesai'
                    : ($cert->days_remaining !== null
                        ? $cert->classificationLabel().' · sisa '.$cert->days_remaining.' hari'
                        : $cert->classificationLabel().($cert->failure_code ? ' · '.$cert->failure_code : ''));
                $when = $cert->checked_at ?? $cert->finished_at ?? $cert->started_at;
                $items[] = [
                    'type' => 'certificate',
                    'badge' => 'SSL',
                    'badge_class' => 'is-certificate',
                    'host' => $target->host,
                    'summary' => Str::limit($detail, 120),
                    'time_wib' => $when !== null ? $when->copy()->timezone('Asia/Jakarta')->format('d/m/Y H.i').' WIB' : '-',
                    'detail_url' => route('targets.show', $target),
                    'detail_label' => 'Detail target →',
                    'wa_url' => $isInconclusive ? null : $waBuilder->forCertificate($certContact, $target, $cert),
                    'wa_division' => $certContact?->displayDivision() ?? $defs[IncidentContact::TYPE_CERTIFICATE]['default_division'],
                    'can_report_wa' => ! $isInconclusive,
                    'redirect_action' => null,
                    'mute_action' => [
                        'target_id' => $target->id,
                        'incident_type' => IncidentContact::TYPE_CERTIFICATE,
                        'condition_key' => $certCondKey,
                    ],
                ];
            }
        }

        $redirectAdvisor = new SameHostRedirectSuggestion;
        foreach ($targets as $target) {
            if (! $target->is_active) {
                continue;
            }
            $scan = $target->latestEvaluatedScan;
            if (! $scan instanceof Scan || $scan->status !== 'partial') {
                continue;
            }
            $suggestion = $redirectAdvisor->suggest($target, $scan);
            if ($suggestion === null) {
                continue;
            }
            $when = $scan->finished_at ?? $scan->started_at;
            $items[] = [
                'type' => 'availability',
                'badge' => 'Redirect',
                'badge_class' => 'is-redirect',
                'host' => $target->host,
                'summary' => Str::limit('Dialihkan (HTTP '.$suggestion['status'].') ke '.$suggestion['path'].' · konten belum terbaca', 120),
                'time_wib' => $when !== null ? $when->copy()->timezone('Asia/Jakarta')->format('d/m/Y H.i').' WIB' : '-',
                'detail_url' => route('targets.show', $target),
                'detail_label' => 'Detail target →',
                'wa_url' => null,
                'wa_division' => '',
                'can_report_wa' => false,
                'redirect_action' => [
                    'url' => route('targets.apply-redirect-path', $target),
                    'version' => (int) $target->version,
                    'scan_id' => $suggestion['scan_id'],
                    'path' => $suggestion['path'],
                    'label' => 'Gunakan '.Str::limit($suggestion['path'], 24),
                ],
                'mute_action' => null,
            ];
        }

        foreach ($targets as $target) {
            if (! $target->is_active || isset($targetsWithJudolFinding[(int) $target->id])) {
                continue;
            }
            $scan = $target->latestEvaluatedScan;
            if (! $scan instanceof Scan || $scan->status !== 'completed') {
                continue;
            }
            $statuses = [];
            $inconclusiveIdentities = [];
            foreach ($scan->observations as $observation) {
                $status = $observation->getAttribute('analysis_status');
                if (! is_string($status) || $status === '') {
                    continue;
                }
                $statuses[] = $status;
                if ($status === 'inconclusive') {
                    $identity = $observation->getAttribute('identity');
                    if (is_string($identity) && $identity !== '') {
                        $inconclusiveIdentities[] = $identity;
                    }
                }
            }
            if ($inconclusiveIdentities === [] || in_array('suspicious_content', $statuses, true)) {
                continue;
            }
            $contentCondKey = AttentionMute::conditionKeyForInconclusiveContent($inconclusiveIdentities);
            if (isset($mutedMap[$target->id.'|'.IncidentContact::TYPE_JUDOL.'|'.$contentCondKey])) {
                continue;
            }
            $hasNoSignal = in_array('no_signal', $statuses, true);
            $prefix = $hasNoSignal ? 'Sebagian belum pasti' : 'Belum meyakinkan';
            $when = $scan->finished_at ?? $scan->started_at;
            $items[] = [
                'type' => 'judol',
                'badge' => 'Konten',
                'badge_class' => 'is-warn',
                'host' => $target->host,
                'summary' => Str::limit($prefix.' · respons '.implode(', ', $inconclusiveIdentities).' belum cukup bukti', 120),
                'time_wib' => $when !== null ? $when->copy()->timezone('Asia/Jakarta')->format('d/m/Y H.i').' WIB' : '-',
                'detail_url' => route('scans.show', $scan),
                'detail_label' => 'Detail scan →',
                'wa_url' => $waBuilder->forInconclusiveContent($judolContact, $target, $scan, $inconclusiveIdentities, $hasNoSignal),
                'wa_division' => $judolContact?->displayDivision() ?? $defs[IncidentContact::TYPE_JUDOL]['default_division'],
                'can_report_wa' => true,
                'redirect_action' => null,
                'mute_action' => [
                    'target_id' => $target->id,
                    'incident_type' => IncidentContact::TYPE_JUDOL,
                    'condition_key' => $contentCondKey,
                ],
            ];
        }

        return $items;
    }

    /**
     * @return array{
     *     title: string,
     *     host: string,
     *     path: string,
     *     active: bool,
     *     category: string,
     *     color: string,
     *     checked_at: string,
     *     checks: list<array{key: string, title: string, label: string, state: string}>
     * }
     */
    private function buildTargetHoverSummary(
        Target $target,
        bool $hasAvailabilityTable,
        bool $hasCertificateTable,
    ): array {
        $catMeta = $target->serviceCategoryMeta();
        $scan = $target->latestEvaluatedScan;
        $availability = $hasAvailabilityTable ? $target->latestAvailabilityCheck : null;
        $certificate = $hasCertificateTable ? $target->latestCertificateCheck : null;

        $judolCheck = $this->summarizeJudolCheck($scan);
        $httpsCheck = $this->summarizeAvailabilityCheck($availability);
        $sslCheck = $this->summarizeCertificateCheck($certificate);

        $latestAt = null;
        foreach ([
            $scan !== null ? ($scan->finished_at ?? $scan->started_at) : null,
            $availability !== null ? ($availability->finished_at ?? $availability->started_at) : null,
            $certificate !== null ? ($certificate->checked_at ?? $certificate->finished_at ?? $certificate->started_at) : null,
        ] as $candidate) {
            if ($candidate instanceof CarbonInterface && ($latestAt === null || $candidate->greaterThan($latestAt))) {
                $latestAt = $candidate;
            }
        }

        return [
            'title' => $target->displayName(),
            'host' => $target->host,
            'path' => $target->normalizedPath(),
            'active' => (bool) $target->is_active,
            'category' => $catMeta['label'],
            'color' => $catMeta['color'],
            'checked_at' => $latestAt !== null
                ? $latestAt->copy()->timezone('Asia/Jakarta')->format('d M Y, H:i').' WIB'
                : 'Belum ada pemeriksaan tersimpan',
            'checks' => [
                $judolCheck,
                $httpsCheck,
                $sslCheck,
            ],
        ];
    }

    /**
     * @return array{key: string, title: string, label: string, state: string}
     */
    private function summarizeJudolCheck(?Scan $scan): array
    {
        if ($scan === null) {
            return [
                'key' => 'judol',
                'title' => 'Konten / Judol',
                'label' => 'Belum dicek',
                'state' => 'none',
            ];
        }

        $statuses = $scan->observations
            ->pluck('analysis_status')
            ->filter(static fn (mixed $value): bool => is_string($value) && $value !== '')
            ->values();

        if ($statuses->contains('suspicious_content')) {
            return [
                'key' => 'judol',
                'title' => 'Konten / Judol',
                'label' => 'Terindikasi mencurigakan',
                'state' => 'danger',
            ];
        }

        if ($statuses->contains('no_signal') && ! $statuses->contains('inconclusive') && $scan->status === 'completed') {
            return [
                'key' => 'judol',
                'title' => 'Konten / Judol',
                'label' => 'Tidak ada indikasi judol',
                'state' => 'ok',
            ];
        }

        if ($statuses->contains('no_signal')) {
            return [
                'key' => 'judol',
                'title' => 'Konten / Judol',
                'label' => 'Sebagian belum pasti',
                'state' => 'warn',
            ];
        }

        return [
            'key' => 'judol',
            'title' => 'Konten / Judol',
            'label' => 'Belum meyakinkan',
            'state' => 'warn',
        ];
    }

    /**
     * @return array{key: string, title: string, label: string, state: string}
     */
    private function summarizeAvailabilityCheck(?AvailabilityCheck $check): array
    {
        if ($check === null) {
            return [
                'key' => 'https',
                'title' => 'Akses HTTPS',
                'label' => 'Belum dicek',
                'state' => 'none',
            ];
        }

        $httpSuffix = $check->http_status !== null ? ' · HTTP '.$check->http_status : '';

        return match ($check->classification) {
            'responding' => [
                'key' => 'https',
                'title' => 'Akses HTTPS',
                'label' => 'Merespons'.$httpSuffix,
                'state' => 'ok',
            ],
            'responding_with_error' => [
                'key' => 'https',
                'title' => 'Akses HTTPS',
                'label' => 'Error akses'.$httpSuffix,
                'state' => 'warn',
            ],
            'unreachable_from_probe' => [
                'key' => 'https',
                'title' => 'Akses HTTPS',
                'label' => 'Tidak terjangkau',
                'state' => 'danger',
            ],
            default => [
                'key' => 'https',
                'title' => 'Akses HTTPS',
                'label' => 'Belum pasti'.$httpSuffix,
                'state' => 'warn',
            ],
        };
    }

    /**
     * @return array{key: string, title: string, label: string, state: string}
     */
    private function summarizeCertificateCheck(?CertificateCheck $check): array
    {
        if ($check === null) {
            return [
                'key' => 'ssl',
                'title' => 'Sertifikat SSL',
                'label' => 'Belum dicek',
                'state' => 'none',
            ];
        }

        $daysSuffix = $check->days_remaining !== null ? ' · '.$check->days_remaining.' hari' : '';

        return match ($check->classification) {
            'valid' => [
                'key' => 'ssl',
                'title' => 'Sertifikat SSL',
                'label' => 'Valid'.$daysSuffix,
                'state' => 'ok',
            ],
            'expiring_soon' => [
                'key' => 'ssl',
                'title' => 'Sertifikat SSL',
                'label' => 'Segera habis'.$daysSuffix,
                'state' => 'warn',
            ],
            'invalid' => [
                'key' => 'ssl',
                'title' => 'Sertifikat SSL',
                'label' => 'Tidak valid',
                'state' => 'danger',
            ],
            default => [
                'key' => 'ssl',
                'title' => 'Sertifikat SSL',
                'label' => 'Belum pasti',
                'state' => 'warn',
            ],
        };
    }
}
