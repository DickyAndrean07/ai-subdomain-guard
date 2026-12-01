<?php

namespace App\Http\Controllers;

use App\Reports\ReportFilter;
use App\Reports\ScanReportQuery;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class ReportController extends Controller
{
    public function __construct(private readonly ScanReportQuery $reports) {}

    public function index(Request $request): View
    {
        $filter = ReportFilter::fromRequest($request);

        $dataset = $this->reports->dataset($filter);

        return view('reports.index', [
            'dataset' => $dataset,
            'findingsPage' => $dataset['findings']->forPage(max(1, (int) $request->integer('findings_page', 1)), 50),
            'occurrencesPage' => $dataset['occurrences']->forPage(max(1, (int) $request->integer('occurrences_page', 1)), 100),
            'filter' => $filter,
            'limits' => config('reports.limits'),
        ]);
    }

    public function pdf(Request $request): StreamedResponse|RedirectResponse
    {
        $filter = ReportFilter::fromRequest($request);
        $dataset = $this->reports->dataset($filter);
        $limits = config('reports.limits');
        $renderLimits = config('reports.pdf_render_limits');

        if ($dataset['metrics']['new_findings'] > $limits['findings'] || $dataset['metrics']['occurrences'] > $limits['occurrences']) {
            return back()->withErrors(['report' => 'PDF melebihi batas provisional dataset. Persempit periode atau filter sebelum mengunduh.']);
        }

        if ($dataset['metrics']['new_findings'] > $renderLimits['findings'] || $dataset['metrics']['evidence'] > $renderLimits['evidence']) {
            return back()->withErrors(['report' => 'PDF melebihi batas renderer lokal yang telah dibuktikan. Tidak ada baris yang dipotong; persempit filter.']);
        }

        return Response::streamDownload(function () use ($dataset, $filter): void {
            echo Pdf::loadView('reports.pdf', [
                'dataset' => $dataset,
                'filter' => $filter,
                'printedAt' => now()->utc(),
            ])->output();
        }, 'scan-report.pdf', [
            'Content-Type' => 'application/pdf',
            'Cache-Control' => 'private, no-store',
            'Pragma' => 'no-cache',
        ]);
    }
}
