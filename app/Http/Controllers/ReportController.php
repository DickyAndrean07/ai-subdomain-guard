<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Target;
use App\Reports\ReportFilter;
use App\Reports\ReportXlsxExporter;
use App\Reports\ScanReportQuery;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class ReportController extends Controller
{
    public function __construct(
        private readonly ScanReportQuery $reports,
        private readonly ReportXlsxExporter $xlsxExporter,
    ) {}

    public function index(Request $request): View
    {
        $filter = ReportFilter::fromRequest($request);
        $dataset = $this->reports->summary($filter);
        $dayDetail = $filter->selectedDay !== null
            ? $this->reports->dayDetail($filter, $filter->selectedDay)
            : null;

        return view('reports.index', [
            'dataset' => $dataset,
            'targets' => Target::query()->orderBy('host')->get(['id', 'host', 'label']),
            'findingsPage' => $filter->includesJudol()
                ? $this->reports->paginateFindings($filter, 50, max(1, (int) $request->integer('findings_page', 1)))
                : null,
            'occurrencesPage' => $filter->includesJudol()
                ? $this->reports->paginateOccurrences($filter, 100, max(1, (int) $request->integer('occurrences_page', 1)))
                : null,
            'availabilityPage' => $filter->includesAvailability()
                ? $this->reports->paginateAvailabilityChecks($filter, 50, max(1, (int) $request->integer('availability_page', 1)))
                : null,
            'certificatePage' => $filter->includesCertificate()
                ? $this->reports->paginateCertificateChecks($filter, 50, max(1, (int) $request->integer('certificate_page', 1)))
                : null,
            'dayDetail' => $dayDetail,
            'filter' => $filter,
            'limits' => config('reports.limits'),
        ]);
    }

    public function pdf(Request $request): StreamedResponse|RedirectResponse
    {
        $filter = ReportFilter::fromRequest($request);
        $summary = $this->reports->summary($filter);
        $limits = config('reports.limits');
        $renderLimits = config('reports.pdf_render_limits');

        if ($this->exceedsDatasetLimits($filter, $summary, $limits)) {
            return back()->withErrors(['report' => 'PDF melebihi batas provisional dataset. Persempit periode atau filter sebelum mengunduh.']);
        }

        if ($this->exceedsPdfRenderLimits($filter, $summary, $renderLimits)) {
            return back()->withErrors(['report' => 'PDF melebihi batas renderer lokal yang telah dibuktikan. Tidak ada baris yang dipotong; persempit filter.']);
        }

        $dataset = $this->reports->dataset($filter, $summary);
        $filename = sprintf('laporan-scan-%s-%s-sd-%s.pdf', $filter->reportType, $filter->fromLocal, $filter->toLocal);

        return Response::streamDownload(function () use ($dataset, $filter): void {
            echo Pdf::loadView('reports.pdf', [
                'dataset' => $dataset,
                'filter' => $filter,
                'printedAt' => now()->utc(),
            ])->setPaper('a4', 'portrait')->output();
        }, $filename, [
            'Content-Type' => 'application/pdf',
            'Cache-Control' => 'private, no-store',
            'Pragma' => 'no-cache',
        ]);
    }

    public function xlsx(Request $request): StreamedResponse|RedirectResponse
    {
        $filter = ReportFilter::fromRequest($request);
        $summary = $this->reports->summary($filter);
        $limits = config('reports.limits');

        if ($this->exceedsDatasetLimits($filter, $summary, $limits)) {
            return back()->withErrors(['report' => 'Excel melebihi batas provisional dataset. Persempit periode atau filter sebelum mengunduh.']);
        }

        $dataset = $this->reports->dataset($filter, $summary);
        $printedAt = now()->utc()->toImmutable();
        $tempPath = $this->xlsxExporter->writeToTempFile($dataset, $filter, $printedAt);
        $filename = sprintf('laporan-scan-%s-%s-sd-%s.xlsx', $filter->reportType, $filter->fromLocal, $filter->toLocal);

        return Response::streamDownload(function () use ($tempPath): void {
            try {
                $stream = fopen($tempPath, 'rb');
                if ($stream !== false) {
                    fpassthru($stream);
                    fclose($stream);
                }
            } finally {
                @unlink($tempPath);
            }
        }, $filename, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Cache-Control' => 'private, no-store',
            'Pragma' => 'no-cache',
        ]);
    }

    /**
     * @param  array<string, mixed>  $summary
     * @param  array<string, int>  $limits
     */
    private function exceedsDatasetLimits(ReportFilter $filter, array $summary, array $limits): bool
    {
        if ($filter->includesJudol()) {
            if ($summary['metrics']['new_findings'] > ($limits['findings'] ?? 1000)
                || $summary['metrics']['occurrences'] > ($limits['occurrences'] ?? 5000)) {
                return true;
            }
        }

        if ($filter->includesAvailability()
            && $summary['health_summary']['availability']['total'] > ($limits['availability_checks'] ?? 5000)) {
            return true;
        }

        if ($filter->includesCertificate()
            && $summary['health_summary']['certificate']['total'] > ($limits['certificate_checks'] ?? 5000)) {
            return true;
        }

        return false;
    }

    /**
     * @param  array<string, mixed>  $summary
     * @param  array<string, int>  $renderLimits
     */
    private function exceedsPdfRenderLimits(ReportFilter $filter, array $summary, array $renderLimits): bool
    {
        if ($filter->includesJudol()) {
            if ($summary['metrics']['new_findings'] > ($renderLimits['findings'] ?? 20)
                || $summary['metrics']['evidence'] > ($renderLimits['evidence'] ?? 25)
                || $summary['metrics']['occurrences'] > ($renderLimits['occurrences'] ?? 25)) {
                return true;
            }
        }

        if ($filter->includesAvailability()
            && $summary['health_summary']['availability']['total'] > ($renderLimits['availability_checks'] ?? 150)) {
            return true;
        }

        if ($filter->includesCertificate()
            && $summary['health_summary']['certificate']['total'] > ($renderLimits['certificate_checks'] ?? 150)) {
            return true;
        }

        return false;
    }
}
