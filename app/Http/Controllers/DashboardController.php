<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\AvailabilityCheck;
use App\Models\CertificateCheck;
use App\Models\Finding;
use App\Models\Scan;
use App\Models\Target;
use App\Scanning\DatasetGuard;
use App\Support\ServiceCategory;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Schema;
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
        $eagerRelations = ['latestEvaluatedScan.observations:id,scan_id,analysis_status'];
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

        return view('dashboard', [
            'isPublicDataset' => app(DatasetGuard::class)->diagnose('public') === null,
            'day' => $day,
            'todayCounts' => $todayCounts,
            'totalScans' => $totalScans,
            'completedScans' => $completedScans,
            'reviewCount' => Finding::needsReview()->count(),
            'findings' => Finding::needsReview()->with(['target', 'latestOccurrence'])
                ->orderByDesc('last_seen_at')->orderByDesc('id')->limit(4)->get(),
            'activeCount' => Target::active()->count(),
            'targetCount' => $targetCount,
            'categoryBreakdown' => $categoryBreakdown,
            'categoryBarSegments' => $categoryBarSegments,
            'targets' => $targets,
            'targetHoverSummaries' => $targetHoverSummaries,
        ]);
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
                'label' => 'Tidak ada sinyal',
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
                'label' => 'Belum dicek B03',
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
                'label' => 'Belum dicek B04',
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
