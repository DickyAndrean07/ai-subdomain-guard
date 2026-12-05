<?php

namespace App\Http\Controllers;

use App\Models\Finding;
use App\Models\ReviewEvent;
use App\Models\Scan;
use App\Models\Target;
use App\Scanning\DatasetGuard;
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

        return view('dashboard', [
            'isPublicDataset' => app(DatasetGuard::class)->diagnose('public') === null,
            'day' => $day, 'todayCounts' => $todayCounts,
            'reviewCount' => Finding::needsReview()->count(),
            'findings' => Finding::needsReview()->with(['target', 'latestOccurrence'])
                ->orderByDesc('last_seen_at')->orderByDesc('id')->limit(4)->get(),
            'activeCount' => Target::active()->count(),
            'targetCount' => Target::count(),
            'targets' => Target::with('latestScan.observations:id,scan_id,analysis_status')
                ->orderByDesc('is_active')->orderByDesc('id')->limit(15)->get(),
            'activity' => $scans->toBase()->concat($reviews)->sortByDesc('created_at')->take(6),
        ]);
    }
}
