<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Finding;
use App\Models\ReviewEvent;
use App\Models\Scan;
use App\Models\Target;
use App\Scanning\DatasetGuard;
use App\Support\ServiceCategory;
use Illuminate\View\View;

final class DashboardController extends Controller
{
    public function __invoke(): View
    {
        $day = now('Asia/Jakarta')->startOfDay()->toImmutable();
        $todayCounts = Scan::query()->where('started_at', '>=', $day->utc())
            ->where('started_at', '<', $day->addDay()->utc())
            ->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status');

        $scans = Scan::with('target')->latest()->orderByDesc('id')->limit(6)->get();
        $reviews = ReviewEvent::with('finding.target')->latest()->orderByDesc('id')->limit(6)->get();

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

        return view('dashboard', [
            'isPublicDataset' => app(DatasetGuard::class)->diagnose('public') === null,
            'day' => $day,
            'todayCounts' => $todayCounts,
            'reviewCount' => Finding::needsReview()->count(),
            'findings' => Finding::needsReview()->with(['target', 'latestOccurrence'])
                ->orderByDesc('last_seen_at')->orderByDesc('id')->limit(4)->get(),
            'activeCount' => Target::active()->count(),
            'targetCount' => $targetCount,
            'categoryBreakdown' => $categoryBreakdown,
            'categoryBarSegments' => $categoryBarSegments,
            'targets' => Target::with('latestScan.observations:id,scan_id,analysis_status')
                ->orderByDesc('is_active')->orderBy('host')->limit(50)->get(),
            'activity' => $scans->toBase()->concat($reviews)->sortByDesc('created_at')->take(6),
        ]);
    }
}
