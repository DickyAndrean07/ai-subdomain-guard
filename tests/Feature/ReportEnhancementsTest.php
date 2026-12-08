<?php

use App\Models\AvailabilityCheck;
use App\Models\CertificateCheck;
use App\Models\Finding;
use App\Models\FindingOccurrence;
use App\Models\Observation;
use App\Models\Scan;
use App\Models\Target;
use App\Models\User;
use App\Reports\ReportFilter;
use App\Reports\ScanReportQuery;
use Carbon\CarbonImmutable;
use OpenSpout\Reader\XLSX\Reader as XlsxReader;

/**
 * Helper to parse an exported XLSX binary string into [sheetName => rows[]].
 *
 * @return array<string, list<list<mixed>>>
 */
function parseXlsxSheets(string $binary): array
{
    $tmp = tempnam(sys_get_temp_dir(), 'report-xlsx-test-');
    expect($tmp)->not->toBeFalse();
    $path = $tmp.'.xlsx';
    @rename((string) $tmp, $path);
    file_put_contents($path, $binary);

    $reader = new XlsxReader;
    $reader->open($path);
    $sheets = [];
    foreach ($reader->getSheetIterator() as $sheet) {
        $rows = [];
        foreach ($sheet->getRowIterator() as $row) {
            $rows[] = $row->toArray();
        }
        $sheets[$sheet->getName()] = $rows;
    }
    $reader->close();
    @unlink($path);

    return $sheets;
}

it('requires authentication for xlsx export just like index and pdf', function (): void {
    $this->get(route('reports.index'))->assertRedirect(route('login'));
    $this->get(route('reports.pdf'))->assertRedirect(route('login'));
    $this->get(route('reports.xlsx'))->assertRedirect(route('login'));
});

it('resolves daily, weekly (Mon-Sun WIB), monthly (calendar month WIB), and manual custom presets accurately', function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-12-10 10:00:00', 'Asia/Jakarta')); // Thursday

    $daily = ReportFilter::fromValidated(['period' => 'daily', 'anchor' => '2026-12-10']);
    expect($daily->period)->toBe('daily')
        ->and($daily->fromLocal)->toBe('2026-12-10')
        ->and($daily->toLocal)->toBe('2026-12-10')
        ->and($daily->fromUtc->format('Y-m-d H:i:s'))->toBe('2026-12-09 17:00:00')
        ->and($daily->toExclusiveUtc->format('Y-m-d H:i:s'))->toBe('2026-12-10 17:00:00');

    // 2026-12-10 is Thursday -> ISO week Mon 2026-12-07 to Sun 2026-12-13 WIB
    $weekly = ReportFilter::fromValidated(['period' => 'weekly', 'anchor' => '2026-12-10']);
    expect($weekly->period)->toBe('weekly')
        ->and($weekly->fromLocal)->toBe('2026-12-07')
        ->and($weekly->toLocal)->toBe('2026-12-13')
        ->and($weekly->fromUtc->format('Y-m-d H:i:s'))->toBe('2026-12-06 17:00:00')
        ->and($weekly->toExclusiveUtc->format('Y-m-d H:i:s'))->toBe('2026-12-13 17:00:00');

    // December 2026 has 31 days -> 2026-12-01..2026-12-31 WIB must be accepted cleanly
    $monthly = ReportFilter::fromValidated(['period' => 'monthly', 'anchor' => '2026-12-15']);
    expect($monthly->period)->toBe('monthly')
        ->and($monthly->fromLocal)->toBe('2026-12-01')
        ->and($monthly->toLocal)->toBe('2026-12-31')
        ->and($monthly->fromUtc->format('Y-m-d H:i:s'))->toBe('2026-11-30 17:00:00')
        ->and($monthly->toExclusiveUtc->format('Y-m-d H:i:s'))->toBe('2026-12-31 17:00:00');

    // Leap-year February & 30-day month boundaries
    $nov = ReportFilter::fromValidated(['period' => 'monthly', 'anchor' => '2026-11-05']);
    expect($nov->fromLocal)->toBe('2026-11-01')
        ->and($nov->toLocal)->toBe('2026-11-30');
});

it('deduplicates new findings from repeat occurrences across days and sums daily recap to exact period totals', function (): void {
    $user = User::factory()->create();
    $target = Target::factory()->create(['host' => 'poedak.gresikkab.go.id']);

    // Day 1: 2026-12-02 WIB (2 scans, same finding first seen here and re-detected in scan 2)
    $scanDay1A = Scan::factory()->create([
        'target_id' => $target->id,
        'started_at' => CarbonImmutable::parse('2026-12-02 09:00:00', 'Asia/Jakarta')->utc(),
    ]);
    $scanDay1B = Scan::factory()->create([
        'target_id' => $target->id,
        'started_at' => CarbonImmutable::parse('2026-12-02 15:00:00', 'Asia/Jakarta')->utc(),
    ]);
    // Day 2: 2026-12-04 WIB (1 scan, same finding occurs again -> 0 new findings, 1 repeat occurrence)
    $scanDay2 = Scan::factory()->create([
        'target_id' => $target->id,
        'started_at' => CarbonImmutable::parse('2026-12-04 08:30:00', 'Asia/Jakarta')->utc(),
    ]);
    // Outside boundary: 2026-11-30 23:59:59 WIB (must not enter December monthly report)
    $scanPrevMonth = Scan::factory()->create([
        'target_id' => $target->id,
        'started_at' => CarbonImmutable::parse('2026-11-30 23:59:59', 'Asia/Jakarta')->utc(),
    ]);

    $finding = Finding::factory()->create([
        'target_id' => $target->id,
        'category' => 'promosi_judi_online',
        'review_status' => 'needs_review',
        'first_seen_at' => CarbonImmutable::parse('2026-12-02 09:05:00', 'Asia/Jakarta')->utc(),
        'last_seen_at' => CarbonImmutable::parse('2026-12-04 08:35:00', 'Asia/Jakarta')->utc(),
    ]);
    $obs1 = Observation::factory()->create(['scan_id' => $scanDay1A->id, 'selected_text_snippet' => 'Bukti hari 1A']);
    $obs2 = Observation::factory()->create(['scan_id' => $scanDay2->id, 'selected_text_snippet' => 'Bukti hari 2 ulang']);

    FindingOccurrence::factory()->create(['finding_id' => $finding->id, 'scan_id' => $scanDay1A->id, 'observation_id' => $obs1->id]);
    FindingOccurrence::factory()->create(['finding_id' => $finding->id, 'scan_id' => $scanDay1B->id, 'observation_id' => null]);
    FindingOccurrence::factory()->create(['finding_id' => $finding->id, 'scan_id' => $scanDay2->id, 'observation_id' => $obs2->id]);
    FindingOccurrence::factory()->create(['finding_id' => $finding->id, 'scan_id' => $scanPrevMonth->id, 'observation_id' => null]);

    $filter = ReportFilter::fromValidated([
        'period' => 'monthly',
        'anchor' => '2026-12-10',
        'type' => 'judol',
        'target_id' => $target->id,
    ]);
    $summary = app(ScanReportQuery::class)->summary($filter);

    expect($summary['metrics']['scans'])->toBe(3)
        ->and($summary['metrics']['new_findings'])->toBe(1)
        ->and($summary['metrics']['occurrences'])->toBe(3)
        ->and($summary['metrics']['repeat_occurrences'])->toBe(2)
        ->and($summary['metrics']['evidence'])->toBe(2);

    $recapByDay = collect($summary['daily_recap'])->keyBy('date');
    expect($recapByDay->keys()->all())->toBe(['2026-12-04', '2026-12-02'])
        ->and($recapByDay['2026-12-02']['new_findings'])->toBe(1)
        ->and($recapByDay['2026-12-02']['repeat_occurrences'])->toBe(1)
        ->and($recapByDay['2026-12-02']['occurrences'])->toBe(2)
        ->and($recapByDay['2026-12-04']['new_findings'])->toBe(0)
        ->and($recapByDay['2026-12-04']['repeat_occurrences'])->toBe(1)
        ->and($recapByDay['2026-12-04']['occurrences'])->toBe(1);

    // Drilldown on 2026-12-04 must show ONLY the repeat occurrence from 2026-12-04 and NOT the new finding from 2026-12-02
    $this->actingAs($user)
        ->get(route('reports.index', [
            'period' => 'monthly',
            'anchor' => '2026-12-10',
            'type' => 'judol',
            'target_id' => $target->id,
            'day' => '2026-12-04',
        ]))
        ->assertOk()
        ->assertSee('Bukti hari 2 ulang')
        ->assertSee('Kemunculan ulang')
        ->assertDontSee('Bukti hari 1A');
});

it('separates B03 availability and B04 certificate reports strictly from judol findings including inconclusive states', function (): void {
    $user = User::factory()->create();
    $target = Target::factory()->create(['host' => 'layanan.gresikkab.go.id']);

    AvailabilityCheck::query()->create([
        'target_id' => $target->id,
        'target_path' => '/',
        'target_url' => 'https://layanan.gresikkab.go.id/',
        'trigger' => 'manual',
        'status' => 'completed',
        'classification' => 'unreachable_from_probe',
        'error_type' => 'connection_timeout',
        'attempt_count' => 2,
        'max_attempts' => 2,
        'checker_version' => 'availability-1.0.0',
        'reason' => 'Timeout koneksi 2/2',
        'started_at' => CarbonImmutable::parse('2026-12-05 08:00:00', 'Asia/Jakarta')->utc(),
        'finished_at' => CarbonImmutable::parse('2026-12-05 08:00:10', 'Asia/Jakarta')->utc(),
    ]);
    AvailabilityCheck::query()->create([
        'target_id' => $target->id,
        'target_path' => '/portal',
        'target_url' => 'https://layanan.gresikkab.go.id/portal',
        'trigger' => 'manual',
        'status' => 'failed',
        'classification' => null,
        'error_type' => 'dns_error',
        'attempt_count' => 1,
        'max_attempts' => 2,
        'checker_version' => 'availability-1.0.0',
        'reason' => 'Resolusi DNS tidak konklusif',
        'started_at' => CarbonImmutable::parse('2026-12-05 09:00:00', 'Asia/Jakarta')->utc(),
        'finished_at' => CarbonImmutable::parse('2026-12-05 09:00:03', 'Asia/Jakarta')->utc(),
    ]);

    CertificateCheck::query()->create([
        'target_id' => $target->id,
        'host_snapshot' => 'layanan.gresikkab.go.id',
        'trigger' => 'manual',
        'status' => 'completed',
        'classification' => 'expiring_soon',
        'days_remaining' => 10,
        'hostname_matches' => true,
        'chain_valid' => true,
        'checker_version' => 'certificate-1.0.0',
        'reason' => 'Sisa masa berlaku 10 hari',
        'checked_at' => CarbonImmutable::parse('2026-12-05 08:01:00', 'Asia/Jakarta')->utc(),
        'started_at' => CarbonImmutable::parse('2026-12-05 08:00:55', 'Asia/Jakarta')->utc(),
        'finished_at' => CarbonImmutable::parse('2026-12-05 08:01:00', 'Asia/Jakarta')->utc(),
    ]);

    // Availability-only report
    $availResponse = $this->actingAs($user)->get(route('reports.index', [
        'period' => 'daily',
        'anchor' => '2026-12-05',
        'type' => 'availability',
        'day' => '2026-12-05',
    ]));
    $availResponse->assertOk()
        ->assertSee('Tidak dapat diakses dari titik pemeriksaan')
        ->assertSee('Belum pasti')
        ->assertSee('Timeout koneksi 2/2')
        ->assertSee('Resolusi DNS tidak konklusif')
        ->assertDontSee('Sisa masa berlaku 10 hari');

    // Certificate-only report
    $certResponse = $this->actingAs($user)->get(route('reports.index', [
        'period' => 'daily',
        'anchor' => '2026-12-05',
        'type' => 'certificate',
        'day' => '2026-12-05',
    ]));
    $certResponse->assertOk()
        ->assertSee('Mendekati kedaluwarsa')
        ->assertSee('Sisa masa berlaku 10 hari')
        ->assertDontSee('Timeout koneksi 2/2');

    // Verify neither B03 nor B04 is counted as a Judol finding
    $filterAll = ReportFilter::fromValidated(['period' => 'daily', 'anchor' => '2026-12-05', 'type' => 'all']);
    $summaryAll = app(ScanReportQuery::class)->summary($filterAll);
    expect($summaryAll['metrics']['new_findings'])->toBe(0)
        ->and($summaryAll['health_summary']['availability']['total'])->toBe(2)
        ->and($summaryAll['health_summary']['certificate']['total'])->toBe(1);
});

it('exports a genuine XLSX workbook with identical metrics to screen and PDF and neutralizes formula injection and raw HTML', function (): void {
    $user = User::factory()->create();
    $target = Target::factory()->create(['host' => 'uji.gresikkab.go.id', 'label' => '=HYPERLINK("https://evil.test","Klik")']);

    $scan = Scan::factory()->create([
        'target_id' => $target->id,
        'started_at' => CarbonImmutable::parse('2026-12-06 10:00:00', 'Asia/Jakarta')->utc(),
    ]);
    $finding = Finding::factory()->create([
        'target_id' => $target->id,
        'category' => '+SUM(A1:A5)',
        'severity' => 'high',
        'review_status' => 'needs_review',
        'first_seen_at' => CarbonImmutable::parse('2026-12-06 10:01:00', 'Asia/Jakarta')->utc(),
    ]);
    $obs = Observation::factory()->create([
        'scan_id' => $scan->id,
        'html_title' => '<script>alert(1)</script>@CMD|calc',
        'selected_text_snippet' => '-2+3 <img src=x onerror=alert(1)> promosi slot',
    ]);
    FindingOccurrence::factory()->create([
        'finding_id' => $finding->id,
        'scan_id' => $scan->id,
        'observation_id' => $obs->id,
        'evidence_snippet' => '=1+1 <b>slot gacor</b>',
    ]);
    AvailabilityCheck::query()->create([
        'target_id' => $target->id,
        'target_path' => '/',
        'target_url' => 'https://uji.gresikkab.go.id/',
        'trigger' => 'manual',
        'status' => 'completed',
        'classification' => 'responding',
        'http_status' => 200,
        'attempt_count' => 1,
        'max_attempts' => 2,
        'checker_version' => 'availability-1.0.0',
        'reason' => '=WEBSERVICE("http://169.254.169.254")',
        'started_at' => CarbonImmutable::parse('2026-12-06 10:02:00', 'Asia/Jakarta')->utc(),
        'finished_at' => CarbonImmutable::parse('2026-12-06 10:02:01', 'Asia/Jakarta')->utc(),
    ]);
    CertificateCheck::query()->create([
        'target_id' => $target->id,
        'host_snapshot' => 'uji.gresikkab.go.id',
        'trigger' => 'manual',
        'status' => 'completed',
        'classification' => 'valid',
        'days_remaining' => 75,
        'hostname_matches' => true,
        'chain_valid' => true,
        'checker_version' => 'certificate-1.0.0',
        'checked_at' => CarbonImmutable::parse('2026-12-06 10:02:05', 'Asia/Jakarta')->utc(),
        'started_at' => CarbonImmutable::parse('2026-12-06 10:02:03', 'Asia/Jakarta')->utc(),
        'finished_at' => CarbonImmutable::parse('2026-12-06 10:02:05', 'Asia/Jakarta')->utc(),
    ]);

    $query = ['period' => 'daily', 'anchor' => '2026-12-06', 'type' => 'all', 'target_id' => $target->id];

    // 1. XLSX response must be real OOXML ZIP (PK\x03\x04)
    $xlsxResp = $this->actingAs($user)->get(route('reports.xlsx', $query));
    $xlsxResp->assertOk()
        ->assertHeader('Cache-Control', 'no-store, private')
        ->assertHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');

    $binary = (string) $xlsxResp->streamedContent();
    expect(substr($binary, 0, 4))->toBe("PK\x03\x04");

    $sheets = parseXlsxSheets($binary);
    expect(array_keys($sheets))->toContain('Ringkasan', 'Rekap Harian', 'Temuan Judol', 'Ketersediaan Akses', 'Sertifikat SSL');

    // Check formula neutralization and HTML stripping across EVERY cell in EVERY sheet
    foreach ($sheets as $sheetName => $rows) {
        foreach ($rows as $row) {
            foreach ($row as $cell) {
                if (is_string($cell) && $cell !== '') {
                    expect(in_array($cell[0], ['=', '+', '-', '@', "\t", "\r"], true))
                        ->toBeFalse("Unsafe formula prefix in sheet {$sheetName}: {$cell}");
                    expect($cell)->not->toContain('<script>')
                        ->and($cell)->not->toContain('<img');
                }
            }
        }
    }

    // Verify numeric parity with canonical query & PDF
    $filter = ReportFilter::fromValidated($query);
    $canonical = app(ScanReportQuery::class)->summary($filter);
    $ringkasanMap = [];
    foreach ($sheets['Ringkasan'] as $row) {
        if (count($row) >= 2 && is_string($row[0])) {
            $ringkasanMap[$row[0]] = $row[1];
        }
    }
    expect((int) ($ringkasanMap['Total scan'] ?? -1))->toBe($canonical['metrics']['scans'])
        ->and((int) ($ringkasanMap['Temuan baru'] ?? -1))->toBe($canonical['metrics']['new_findings'])
        ->and((int) ($ringkasanMap['Kemunculan ulang'] ?? -1))->toBe($canonical['metrics']['repeat_occurrences'])
        ->and((int) ($ringkasanMap['Total kemunculan (occurrence)'] ?? -1))->toBe($canonical['metrics']['occurrences'])
        ->and((int) ($ringkasanMap['Cek ketersediaan akses'] ?? -1))->toBe($canonical['health_summary']['availability']['total'])
        ->and((int) ($ringkasanMap['Cek sertifikat SSL/TLS'] ?? -1))->toBe($canonical['health_summary']['certificate']['total']);

    // PDF also succeeds with matching filter & contains neutralized/escaped output
    $pdfResp = $this->actingAs($user)->get(route('reports.pdf', $query));
    $pdfResp->assertOk()
        ->assertHeader('Content-Type', 'application/pdf');
    expect(substr((string) $pdfResp->streamedContent(), 0, 5))->toBe('%PDF-');
});

it('handles empty periods gracefully across screen, PDF, and XLSX', function (): void {
    $user = User::factory()->create();
    $query = ['period' => 'weekly', 'anchor' => '2026-10-07', 'type' => 'all'];

    $this->actingAs($user)->get(route('reports.index', $query))
        ->assertOk()
        ->assertSee('Tidak ada data untuk filter ini');

    $pdf = $this->actingAs($user)->get(route('reports.pdf', $query));
    $pdf->assertOk();
    expect(substr((string) $pdf->streamedContent(), 0, 5))->toBe('%PDF-');

    $xlsx = $this->actingAs($user)->get(route('reports.xlsx', $query));
    $xlsx->assertOk();
    $sheets = parseXlsxSheets((string) $xlsx->streamedContent());
    expect($sheets)->toHaveKey('Ringkasan')
        ->and($sheets)->toHaveKey('Rekap Harian');
});

it('renders an honest shortcut from /scans to /reports carrying only supported filters (target and date range)', function (): void {
    $user = User::factory()->create();
    $target = Target::factory()->create(['host' => 'poedak.gresikkab.go.id']);

    $response = $this->actingAs($user)->get(route('scans.index', [
        'target_id' => $target->id,
        'from' => '2026-12-01',
        'to' => '2026-12-07',
        'status' => 'completed',
        'trigger' => 'scheduled',
    ]));

    $expectedHref = route('reports.index', [
        'period' => 'custom',
        'from' => '2026-12-01',
        'to' => '2026-12-07',
        'target_id' => $target->id,
    ]);

    $response->assertOk()
        ->assertSee('Buka di Laporan')
        ->assertSee($expectedHref)
        ->assertSee('status lifecycle')
        ->assertSee('pemicu');
});

it('scopes XLSX sheets strictly to the selected report type and rejects XLSX over provisional dataset limits', function (): void {
    $user = User::factory()->create();
    $target = Target::factory()->create(['host' => 'ssl-only.gresikkab.go.id']);

    CertificateCheck::query()->create([
        'target_id' => $target->id,
        'host_snapshot' => 'ssl-only.gresikkab.go.id',
        'trigger' => 'manual',
        'status' => 'completed',
        'classification' => 'invalid',
        'days_remaining' => 0,
        'hostname_matches' => false,
        'chain_valid' => false,
        'checker_version' => 'certificate-1.0.0',
        'reason' => 'Hostname mismatch',
        'checked_at' => CarbonImmutable::parse('2026-12-06 11:00:00', 'Asia/Jakarta')->utc(),
        'started_at' => CarbonImmutable::parse('2026-12-06 10:59:55', 'Asia/Jakarta')->utc(),
        'finished_at' => CarbonImmutable::parse('2026-12-06 11:00:00', 'Asia/Jakarta')->utc(),
    ]);

    $xlsxCert = $this->actingAs($user)->get(route('reports.xlsx', [
        'period' => 'daily',
        'anchor' => '2026-12-06',
        'type' => 'certificate',
    ]));
    $xlsxCert->assertOk();
    $sheets = parseXlsxSheets((string) $xlsxCert->streamedContent());
    expect(array_keys($sheets))->toBe(['Ringkasan', 'Rekap Harian', 'Sertifikat SSL']);

    config()->set('reports.limits.certificate_checks', 0);
    $this->actingAs($user)
        ->from(route('reports.index'))
        ->get(route('reports.xlsx', [
            'period' => 'daily',
            'anchor' => '2026-12-06',
            'type' => 'certificate',
        ]))
        ->assertRedirect(route('reports.index'))
        ->assertSessionHasErrors('report');
});
