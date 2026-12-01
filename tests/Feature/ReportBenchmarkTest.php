<?php

use App\Models\Finding;
use App\Models\Scan;
use App\Models\Target;
use App\Models\User;
use App\Reports\ReportFilter;
use App\Reports\ScanReportQuery;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

it('benchmarks the provisional report limits on an isolated fixture database', function (): void {
    $target = Target::factory()->create(['host' => 'benchmark.fixture.test']);
    User::factory()->create();
    $timestamp = '2026-12-02 02:00:00';

    $findings = [];
    for ($i = 0; $i < 1000; $i++) {
        $findings[] = [
            'target_id' => $target->id,
            'checker_type' => 'fixture',
            'category' => 'suspicious_content',
            'fingerprint' => hash('sha256', 'benchmark-finding-'.$i),
            'severity' => 'medium',
            'review_status' => 'needs_review',
            'first_seen_at' => $timestamp,
            'last_seen_at' => $timestamp,
            'created_at' => $timestamp,
            'updated_at' => $timestamp,
        ];
    }
    foreach (array_chunk($findings, 100) as $chunk) {
        DB::table('findings')->insert($chunk);
    }

    $scans = [];
    for ($i = 0; $i < 5000; $i++) {
        $scans[] = [
            'target_id' => $target->id,
            'trigger' => 'manual',
            'user_id' => null,
            'status' => 'completed',
            'started_at' => $timestamp,
            'finished_at' => $timestamp,
            'checker_version' => 'benchmark',
            'configuration' => json_encode([]),
            'failure_reason' => null,
            'created_at' => $timestamp,
            'updated_at' => $timestamp,
        ];
    }
    foreach (array_chunk($scans, 400) as $chunk) {
        DB::table('scans')->insert($chunk);
    }

    $findingIds = Finding::query()->where('target_id', $target->id)->orderBy('id')->pluck('id')->all();
    $scanIds = Scan::query()->where('target_id', $target->id)->orderBy('id')->pluck('id')->all();
    $occurrences = [];
    foreach ($scanIds as $index => $scanId) {
        $occurrences[] = [
            'finding_id' => $findingIds[$index % 1000],
            'scan_id' => $scanId,
            'observation_id' => null,
            'evidence_snippet' => null,
            'created_at' => $timestamp,
            'updated_at' => $timestamp,
        ];
    }
    foreach (array_chunk($occurrences, 400) as $chunk) {
        DB::table('finding_occurrences')->insert($chunk);
    }

    $filter = ReportFilter::fromValidated(['from' => '2026-12-02', 'to' => '2026-12-02', 'target_id' => $target->id]);
    $queryStart = microtime(true);
    $dataset = app(ScanReportQuery::class)->dataset($filter);
    $queryMs = (microtime(true) - $queryStart) * 1000;

    $renderStart = microtime(true);
    $renderRejected = $dataset['metrics']['new_findings'] > (int) config('reports.pdf_render_limits.findings')
        || $dataset['metrics']['evidence'] > (int) config('reports.pdf_render_limits.evidence');
    $pdf = '';
    $pages = [];
    if (! $renderRejected) {
        $pdf = Pdf::loadView('reports.pdf', ['dataset' => $dataset, 'filter' => $filter, 'printedAt' => CarbonImmutable::now('UTC')])->output();
        $path = tempnam(sys_get_temp_dir(), 't13-report-');
        file_put_contents($path, $pdf);
        $pdfInfo = shell_exec('pdfinfo '.escapeshellarg($path));
        @unlink($path);
        preg_match('/Pages:\s+(\d+)/', (string) $pdfInfo, $pages);
    }
    $renderMs = (microtime(true) - $renderStart) * 1000;

    expect($dataset['metrics']['new_findings'])->toBe(1000)
        ->and($dataset['metrics']['occurrences'])->toBe(5000)
        ->and($renderRejected)->toBeTrue();

    fwrite(STDERR, sprintf(
        "T13 benchmark: query_ms=%.2f render_ms=%.2f render_status=%s peak_memory_bytes=%d pdf_bytes=%d pages=%d\n",
        $queryMs,
        $renderMs,
        $renderRejected ? 'rejected_renderer_limit' : 'rendered',
        memory_get_peak_usage(true),
        strlen($pdf),
        (int) ($pages[1] ?? 0),
    ));
})->group('benchmark');
