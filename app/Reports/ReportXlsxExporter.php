<?php

declare(strict_types=1);

namespace App\Reports;

use App\Models\AvailabilityCheck;
use App\Models\CertificateCheck;
use App\Models\Finding;
use App\Models\FindingOccurrence;
use App\Models\Observation;
use App\Models\Scan;
use App\Models\Target;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Collection;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\XLSX\Options;
use OpenSpout\Writer\XLSX\Writer;

final class ReportXlsxExporter
{
    /**
     * Neutralize raw HTML tags, control chars, and spreadsheet formula injection (=, +, -, @, tab, CR, LF).
     */
    public static function sanitizeCell(?string $value): string
    {
        if ($value === null || $value === '') {
            return '';
        }

        // Remove raw HTML tags & decode safe text entities once, then strip tags again to prevent nested payloads.
        $plain = strip_tags(html_entity_decode(strip_tags($value), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        $plain = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]+/u', ' ', $plain) ?? '';
        $plain = preg_replace('/[ \t\r\n]+/u', ' ', $plain) ?? '';
        $plain = trim($plain);

        if ($plain === '') {
            return '';
        }

        $firstChar = $plain[0];
        if (in_array($firstChar, ['=', '+', '-', '@', "\t", "\r", "\n"], true)) {
            return "'".$plain;
        }

        return $plain;
    }

    /**
     * Generate a genuine OOXML .xlsx file at a temporary path and return its absolute path.
     * Caller MUST delete the temporary file after streaming it.
     *
     * @param  array{
     *     dataset_mode: string,
     *     filters: array<string, mixed>,
     *     metrics: array<string, int>,
     *     scan_lifecycle: array<int, array{status: string, trigger: string, count: int}>,
     *     review_statuses: array<int, array{status: string, count: int}>,
     *     health_summary: array{
     *         availability: array{total: int, by_classification: array<int, array{classification: string, label: string, count: int}>},
     *         certificate: array{total: int, by_classification: array<int, array{classification: string, label: string, count: int}>}
     *     },
     *     daily_recap: list<array{
     *         date: string,
     *         date_label: string,
     *         scans: int,
     *         new_findings: int,
     *         repeat_occurrences: int,
     *         occurrences: int,
     *         evidence: int,
     *         availability_total: int,
     *         availability_by_classification: array<string, int>,
     *         certificate_total: int,
     *         certificate_by_classification: array<string, int>
     *     }>,
     *     findings: Collection<int, Finding>,
     *     occurrences: Collection<int, FindingOccurrence>,
     *     occurrence_is_repeat: array<int, bool>,
     *     evidence: Collection<int, FindingOccurrence>,
     *     availability_checks: Collection<int, AvailabilityCheck>,
     *     certificate_checks: Collection<int, CertificateCheck>
     * }  $dataset
     */
    public function writeToTempFile(array $dataset, ReportFilter $filter, CarbonImmutable $printedAtUtc): string
    {
        $tmpBase = tempnam(sys_get_temp_dir(), 'ai-subdomain-guard-report-');
        if ($tmpBase === false) {
            throw new \RuntimeException('Tidak dapat membuat berkas sementara untuk ekspor Excel.');
        }

        $xlsxPath = $tmpBase.'.xlsx';
        @rename($tmpBase, $xlsxPath);

        $options = new Options;
        $writer = new Writer($options);
        $writer->openToFile($xlsxPath);

        $headerStyle = new Style(fontBold: true, backgroundColor: 'E5EED8');
        $sectionStyle = new Style(fontBold: true);

        try {
            $this->writeSummarySheet($writer, $dataset, $filter, $printedAtUtc, $headerStyle, $sectionStyle);
            $this->writeDailyRecapSheet($writer, $dataset, $filter, $headerStyle);

            if ($filter->includesJudol()) {
                $this->writeJudolFindingsSheet($writer, $dataset, $headerStyle);
                $this->writeOccurrencesEvidenceSheet($writer, $dataset, $headerStyle);
            }

            if ($filter->includesAvailability()) {
                $this->writeAvailabilitySheet($writer, $dataset, $headerStyle);
            }

            if ($filter->includesCertificate()) {
                $this->writeCertificateSheet($writer, $dataset, $headerStyle);
            }
        } finally {
            $writer->close();
        }

        return $xlsxPath;
    }

    /**
     * @param  array<string, mixed>  $dataset
     */
    private function writeSummarySheet(
        Writer $writer,
        array $dataset,
        ReportFilter $filter,
        CarbonImmutable $printedAtUtc,
        Style $headerStyle,
        Style $sectionStyle,
    ): void {
        $writer->getCurrentSheet()->setName('Ringkasan');

        $isPublic = ($dataset['dataset_mode'] ?? 'fixture') === 'public';
        $metrics = $dataset['metrics'];
        $health = $dataset['health_summary'];

        $writer->addRow(Row::fromValuesWithStyle(['Laporan Pemantauan AI Subdomain Guard'], $sectionStyle));
        $writer->addRow(Row::fromValues(['Mode dataset', $isPublic ? 'Publik (cakupan resmi terdaftar)' : 'Fixture / simulasi lokal']));
        $writer->addRow(Row::fromValues(['Mode periode', $filter->periodLabel()]));
        $writer->addRow(Row::fromValues(['Periode (WIB)', $filter->fromLocal.' s.d. '.$filter->toLocal.' ('.ReportFilter::TIMEZONE.')']));
        $writer->addRow(Row::fromValues(['Jenis laporan', $filter->reportTypeLabel()]));
        $writer->addRow(Row::fromValues(['Target ID', $filter->targetIds === [] ? 'Semua target' : implode(', ', $filter->targetIds)]));
        if ($filter->includesJudol()) {
            $writer->addRow(Row::fromValues(['Kategori temuan', self::sanitizeCell($filter->category) ?: 'Semua kategori']));
            $writer->addRow(Row::fromValues(['Status review', $filter->reviewStatus ?? 'Semua status']));
        }
        $writer->addRow(Row::fromValues(['Dicetak pada (WIB)', $printedAtUtc->timezone(ReportFilter::TIMEZONE)->format('Y-m-d H:i:s').' WIB']));
        $writer->addRow(Row::fromValues(['Dicetak pada (UTC)', $printedAtUtc->toIso8601String()]));
        $writer->addRow(Row::fromValues([
            'Catatan batas & non-vonis',
            $isPublic
                ? 'Data tersimpan pada halaman exact terdaftar. Pemeriksaan Ketersediaan Akses dan Sertifikat SSL/TLS terpisah dari indikasi judol serta bukan vonis situs down atau insiden terkonfirmasi.'
                : 'Data fixture/simulasi lokal, bukan klaim pemeriksaan publik. Pemeriksaan Ketersediaan Akses dan Sertifikat SSL/TLS terpisah dari indikasi judol serta bukan vonis situs down atau insiden terkonfirmasi.',
        ]));
        $writer->addRow(Row::fromValues([]));

        $writer->addRow(Row::fromValuesWithStyle(['Metrik', 'Jumlah'], $headerStyle));

        if ($filter->includesJudol()) {
            $writer->addRow(Row::fromValues(['Total scan', (int) $metrics['scans']]));
            $writer->addRow(Row::fromValues(['Scan dengan finding cocok', (int) $metrics['matching_scans']]));
            $writer->addRow(Row::fromValues(['Temuan baru', (int) $metrics['new_findings']]));
            $writer->addRow(Row::fromValues(['Kemunculan ulang', (int) $metrics['repeat_occurrences']]));
            $writer->addRow(Row::fromValues(['Total kemunculan (occurrence)', (int) $metrics['occurrences']]));
            $writer->addRow(Row::fromValues(['Evidence terhubung', (int) $metrics['evidence']]));
        }

        if ($filter->includesAvailability()) {
            $writer->addRow(Row::fromValues(['Cek ketersediaan akses', (int) $health['availability']['total']]));
            foreach ($health['availability']['by_classification'] as $row) {
                $writer->addRow(Row::fromValues(['  - Akses: '.$row['label'], (int) $row['count']]));
            }
        }

        if ($filter->includesCertificate()) {
            $writer->addRow(Row::fromValues(['Cek sertifikat SSL/TLS', (int) $health['certificate']['total']]));
            foreach ($health['certificate']['by_classification'] as $row) {
                $writer->addRow(Row::fromValues(['  - SSL/TLS: '.$row['label'], (int) $row['count']]));
            }
        }
    }

    /**
     * @param  array<string, mixed>  $dataset
     */
    private function writeDailyRecapSheet(Writer $writer, array $dataset, ReportFilter $filter, Style $headerStyle): void
    {
        $writer->addNewSheetAndMakeItCurrent()->setName('Rekap Harian');

        $headers = ['Tanggal (WIB)'];
        if ($filter->includesJudol()) {
            array_push($headers, 'Total Scan', 'Temuan Baru', 'Kemunculan Ulang', 'Total Kemunculan', 'Evidence Terhubung');
        }
        if ($filter->includesAvailability()) {
            array_push($headers, 'Cek Akses', 'Akses: Merespons', 'Akses: Error / Dibatasi', 'Akses: Tidak Terjangkau', 'Akses: Belum Pasti');
        }
        if ($filter->includesCertificate()) {
            array_push($headers, 'Cek SSL/TLS', 'SSL: Valid', 'SSL: Mendekati Kedaluwarsa', 'SSL: Tidak Valid', 'SSL: Belum Pasti');
        }

        $writer->addRow(Row::fromValuesWithStyle($headers, $headerStyle));

        $dailyRecap = $dataset['daily_recap'];
        if ($dailyRecap === []) {
            $writer->addRow(Row::fromValues(['Tidak ada data pemeriksaan atau temuan pada periode ini.']));

            return;
        }

        foreach ($dailyRecap as $day) {
            $row = [$day['date']];
            if ($filter->includesJudol()) {
                array_push(
                    $row,
                    (int) $day['scans'],
                    (int) $day['new_findings'],
                    (int) $day['repeat_occurrences'],
                    (int) $day['occurrences'],
                    (int) $day['evidence'],
                );
            }
            if ($filter->includesAvailability()) {
                $avail = $day['availability_by_classification'];
                array_push(
                    $row,
                    (int) $day['availability_total'],
                    (int) ($avail['responding'] ?? 0),
                    (int) ($avail['responding_with_error'] ?? 0),
                    (int) ($avail['unreachable_from_probe'] ?? 0),
                    (int) ($avail['inconclusive'] ?? 0),
                );
            }
            if ($filter->includesCertificate()) {
                $cert = $day['certificate_by_classification'];
                array_push(
                    $row,
                    (int) $day['certificate_total'],
                    (int) ($cert['valid'] ?? 0),
                    (int) ($cert['expiring_soon'] ?? 0),
                    (int) ($cert['invalid'] ?? 0),
                    (int) ($cert['inconclusive'] ?? 0),
                );
            }

            $writer->addRow(Row::fromValues($row));
        }
    }

    /**
     * @param  array<string, mixed>  $dataset
     */
    private function writeJudolFindingsSheet(Writer $writer, array $dataset, Style $headerStyle): void
    {
        $writer->addNewSheetAndMakeItCurrent()->setName('Temuan Judol');
        $writer->addRow(Row::fromValuesWithStyle([
            'ID Temuan',
            'Target Host',
            'Nama Layanan',
            'Kategori',
            'Severity',
            'Status Review',
            'Pertama Terlihat (WIB)',
            'Terakhir Terlihat (WIB)',
        ], $headerStyle));

        /** @var Collection<int, Finding> $findings */
        $findings = $dataset['findings'];
        if ($findings->isEmpty()) {
            $writer->addRow(Row::fromValues(['Tidak ada temuan baru pada filter ini.']));

            return;
        }

        foreach ($findings as $finding) {
            $target = $finding->target;
            $writer->addRow(Row::fromValues([
                (int) $finding->id,
                self::sanitizeCell($target instanceof Target ? $target->host : 'Tidak tersedia'),
                self::sanitizeCell($target instanceof Target ? $target->displayName() : 'Tidak tersedia'),
                self::sanitizeCell($finding->category),
                self::sanitizeCell($finding->severity),
                self::sanitizeCell($finding->review_status),
                $this->formatWib($finding->first_seen_at),
                $this->formatWib($finding->last_seen_at),
            ]));
        }
    }

    /**
     * @param  array<string, mixed>  $dataset
     */
    private function writeOccurrencesEvidenceSheet(Writer $writer, array $dataset, Style $headerStyle): void
    {
        $writer->addNewSheetAndMakeItCurrent()->setName('Occurrence & Bukti');
        $writer->addRow(Row::fromValuesWithStyle([
            'ID Occurrence',
            'ID Temuan',
            'Jenis Kemunculan',
            'ID Scan',
            'Waktu Scan (WIB)',
            'Target Host',
            'Identitas',
            'Judul Tersanitasi',
            'Cuplikan Bukti Tersanitasi',
            'Status Analisis',
            'Alasan Analisis',
        ], $headerStyle));

        /** @var Collection<int, FindingOccurrence> $occurrences */
        $occurrences = $dataset['occurrences'];
        /** @var array<int, bool> $isRepeatMap */
        $isRepeatMap = $dataset['occurrence_is_repeat'];

        if ($occurrences->isEmpty()) {
            $writer->addRow(Row::fromValues(['Tidak ada kemunculan temuan pada filter ini.']));

            return;
        }

        foreach ($occurrences as $occ) {
            $obs = $occ->observation;
            $finding = $occ->finding;
            $target = $finding instanceof Finding ? $finding->target : null;
            $scan = $occ->scan;
            $isRepeat = $isRepeatMap[(int) $occ->id] ?? false;

            $writer->addRow(Row::fromValues([
                (int) $occ->id,
                (int) $occ->finding_id,
                $isRepeat ? 'Kemunculan ulang' : 'Temuan baru',
                (int) $occ->scan_id,
                $this->formatWib($scan instanceof Scan ? $scan->started_at : null),
                self::sanitizeCell($target instanceof Target ? $target->host : 'Tidak tersedia'),
                self::sanitizeCell($obs instanceof Observation ? $obs->identity : 'Tidak terhubung'),
                self::sanitizeCell($obs instanceof Observation && $obs->html_title !== null ? $obs->html_title : 'Tidak tersedia'),
                self::sanitizeCell(($obs instanceof Observation && $obs->selected_text_snippet !== null ? $obs->selected_text_snippet : null) ?? $occ->evidence_snippet ?? 'Tidak tersedia'),
                self::sanitizeCell($obs instanceof Observation && $obs->analysis_status !== null ? $obs->analysis_status : 'Tidak tersedia'),
                self::sanitizeCell($obs instanceof Observation && $obs->analysis_reason !== null ? $obs->analysis_reason : 'Tidak tersedia'),
            ]));
        }
    }

    /**
     * @param  array<string, mixed>  $dataset
     */
    private function writeAvailabilitySheet(Writer $writer, array $dataset, Style $headerStyle): void
    {
        $writer->addNewSheetAndMakeItCurrent()->setName('Ketersediaan Akses');
        $writer->addRow(Row::fromValuesWithStyle([
            'ID Cek',
            'Waktu (WIB)',
            'Target Host',
            'URL Exact',
            'Status Proses',
            'Klasifikasi',
            'HTTP Status / Error',
            'Percobaan',
            'Scan Terhubung',
            'Catatan',
        ], $headerStyle));

        /** @var Collection<int, AvailabilityCheck> $checks */
        $checks = $dataset['availability_checks'];
        if ($checks->isEmpty()) {
            $writer->addRow(Row::fromValues(['Tidak ada pemeriksaan ketersediaan akses pada filter ini.']));

            return;
        }

        foreach ($checks as $check) {
            $target = $check->target;
            $detail = $check->http_status !== null
                ? 'HTTP '.$check->http_status
                : (self::sanitizeCell($check->error_type) ?: 'Tidak tersedia');

            $writer->addRow(Row::fromValues([
                (int) $check->id,
                $this->formatWib($check->finished_at ?? $check->created_at),
                self::sanitizeCell($target instanceof Target ? $target->host : 'Tidak tersedia'),
                self::sanitizeCell($check->target_url),
                self::sanitizeCell($check->status),
                ScanReportQuery::availabilityClassificationLabel($check->classification),
                $detail,
                $check->attempt_count.'/'.$check->max_attempts,
                $check->scan_id !== null ? '#'.$check->scan_id : 'Tidak terhubung',
                self::sanitizeCell($check->reason ?: $check->in_app_notice ?: 'Tidak ada catatan'),
            ]));
        }
    }

    /**
     * @param  array<string, mixed>  $dataset
     */
    private function writeCertificateSheet(Writer $writer, array $dataset, Style $headerStyle): void
    {
        $writer->addNewSheetAndMakeItCurrent()->setName('Sertifikat SSL');
        $writer->addRow(Row::fromValuesWithStyle([
            'ID Cek',
            'Waktu (WIB)',
            'Target Host',
            'Hostname:443',
            'Status Proses',
            'Klasifikasi',
            'Sisa Hari',
            'Berlaku Sampai (WIB)',
            'Hostname Cocok',
            'Chain Valid',
            'Issuer',
            'Scan Terhubung',
            'Catatan',
        ], $headerStyle));

        /** @var Collection<int, CertificateCheck> $checks */
        $checks = $dataset['certificate_checks'];
        if ($checks->isEmpty()) {
            $writer->addRow(Row::fromValues(['Tidak ada pemeriksaan sertifikat SSL/TLS pada filter ini.']));

            return;
        }

        foreach ($checks as $check) {
            $target = $check->target;
            $writer->addRow(Row::fromValues([
                (int) $check->id,
                $this->formatWib($check->checked_at ?? $check->finished_at ?? $check->created_at),
                self::sanitizeCell($target instanceof Target ? $target->host : $check->host_snapshot),
                self::sanitizeCell($check->host_snapshot.':443'),
                self::sanitizeCell($check->status),
                ScanReportQuery::certificateClassificationLabel($check->classification),
                $check->days_remaining !== null ? (int) $check->days_remaining : 'Tidak tersedia',
                $this->formatWib($check->valid_to),
                $check->hostname_matches === true ? 'Cocok' : ($check->hostname_matches === false ? 'Tidak cocok' : 'Belum pasti'),
                $check->chain_valid === true ? 'Valid' : ($check->chain_valid === false ? 'Tidak valid' : 'Belum pasti'),
                self::sanitizeCell($check->issuer_cn ?: ($check->subject_cn ?: 'Tidak tersedia')),
                $check->scan_id !== null ? '#'.$check->scan_id : 'Tidak terhubung',
                self::sanitizeCell($check->reason ?: ($check->failure_code ?: 'Tidak ada catatan')),
            ]));
        }
    }

    private function formatWib(?CarbonInterface $at): string
    {
        return $at instanceof CarbonInterface
            ? $at->copy()->timezone(ReportFilter::TIMEZONE)->format('Y-m-d H:i:s').' WIB'
            : 'Tidak tersedia';
    }
}
