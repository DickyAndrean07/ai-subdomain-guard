<!doctype html>
@php
    $isPublic = ($dataset['dataset_mode'] ?? 'fixture') === 'public';
    $healthSummary = $dataset['health_summary'] ?? [
        'availability' => ['total' => 0, 'by_classification' => []],
        'certificate' => ['total' => 0, 'by_classification' => []],
    ];
    $dailyRecap = $dataset['daily_recap'] ?? [];
    $isRepeatMap = $dataset['occurrence_is_repeat'] ?? [];

    $bulanId = [
        1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April',
        5 => 'Mei', 6 => 'Juni', 7 => 'Juli', 8 => 'Agustus',
        9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember',
    ];
    $formatTanggalId = static function (?string $ymd) use ($bulanId): string {
        if ($ymd === null || $ymd === '') {
            return '-';
        }
        $dt = \Carbon\CarbonImmutable::createFromFormat('!Y-m-d', $ymd, \App\Reports\ReportFilter::TIMEZONE);
        if (! $dt instanceof \Carbon\CarbonImmutable) {
            return $ymd;
        }

        return $dt->day.' '.($bulanId[$dt->month] ?? $dt->format('M')).' '.$dt->year;
    };
    $printedWib = $printedAt->copy()->timezone(\App\Reports\ReportFilter::TIMEZONE);
    $tanggalSurat = $printedWib->day.' '.($bulanId[$printedWib->month] ?? $printedWib->format('M')).' '.$printedWib->year;
    $periodeText = $filter->fromLocal === $filter->toLocal
        ? $formatTanggalId($filter->fromLocal)
        : $formatTanggalId($filter->fromLocal).' s.d. '.$formatTanggalId($filter->toLocal);

    $reviewLabel = static fn (?string $st): string => match ($st) {
        'needs_review' => 'Menunggu tinjauan',
        'confirmed' => 'Terkonfirmasi',
        'dismissed' => 'Ditolak (bukan indikasi)',
        'resolved' => 'Selesai ditangani',
        default => $st ?: 'Belum ditentukan',
    };
    $severityLabel = static fn (?string $sev): string => match ($sev) {
        'high' => 'Tinggi',
        'medium' => 'Sedang',
        'low' => 'Rendah',
        default => $sev ?: '-',
    };
    $identityLabel = static fn (?string $id): string => match ($id) {
        'regular_user' => 'Pengunjung biasa',
        'bot_simulated' => 'Bot simulasi',
        default => 'Tidak terhubung',
    };
    $errorLabel = static fn (?string $err): string => match ($err) {
        'connection_timeout', 'timeout' => 'Timeout koneksi',
        'dns_temporary_failure', 'dns_error' => 'Gangguan resolusi DNS',
        'connection_refused' => 'Koneksi ditolak server',
        'tls_handshake_timeout' => 'Timeout handshake SSL/TLS',
        default => $err ? str_replace('_', ' ', $err) : 'Kendala koneksi',
    };

    $targetScopeText = $filter->targetIds === []
        ? 'Seluruh subdomain terdaftar'
        : 'Target terpilih (ID: '.implode(', ', $filter->targetIds).')';
@endphp
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>Laporan Pemantauan Layanan Digital — Subdomain Guard</title>
    <style>
        @page {
            size: A4 portrait;
            margin: 16mm 18mm 20mm 18mm;
        }
        body {
            font-family: "DejaVu Serif", Georgia, serif;
            font-size: 9.8pt;
            line-height: 1.44;
            color: #111111;
            margin: 0;
        }
        .kop {
            text-align: center;
            padding-bottom: 8px;
            border-bottom: 3px solid #111111;
            margin-bottom: 2px;
        }
        .kop-line-thin {
            border-top: 1px solid #111111;
            margin-bottom: 14px;
        }
        .kop-instansi {
            font-family: "DejaVu Sans", sans-serif;
            font-size: 12pt;
            font-weight: bold;
            letter-spacing: 0.4px;
            margin: 0;
            text-transform: uppercase;
        }
        .kop-dinas {
            font-family: "DejaVu Sans", sans-serif;
            font-size: 13.5pt;
            font-weight: bold;
            letter-spacing: 0.3px;
            margin: 2px 0;
            text-transform: uppercase;
        }
        .kop-sub {
            font-family: "DejaVu Sans", sans-serif;
            font-size: 8.5pt;
            color: #333333;
            margin: 2px 0 0 0;
        }
        .kop-fixture-banner {
            margin-top: 6px;
            display: inline-block;
            border: 1px solid #555555;
            background: #f5f5f5;
            padding: 2px 10px;
            font-family: "DejaVu Sans", sans-serif;
            font-size: 8pt;
            font-weight: bold;
            letter-spacing: 0.4px;
        }
        .meta-grid {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 12px;
        }
        .meta-grid td {
            border: none;
            padding: 1.5px 0;
            vertical-align: top;
            font-size: 9.8pt;
        }
        .meta-label {
            width: 112px;
        }
        .meta-colon {
            width: 12px;
            text-align: center;
        }
        .meta-date {
            text-align: right;
            white-space: nowrap;
        }
        .intro {
            text-align: justify;
            text-indent: 28px;
            margin: 10px 0 12px 0;
        }
        h2.section-title {
            font-family: "DejaVu Sans", sans-serif;
            font-size: 10.5pt;
            font-weight: bold;
            margin: 14px 0 6px 0;
            padding-bottom: 2px;
            border-bottom: 1px solid #cccccc;
            page-break-after: avoid;
        }
        .summary-list {
            margin: 4px 0 8px 0;
            padding-left: 20px;
        }
        .summary-list li {
            margin-bottom: 5px;
            text-align: justify;
            page-break-inside: avoid;
        }
        .summary-kv {
            width: 100%;
            border-collapse: collapse;
            margin: 3px 0 4px 10px;
        }
        .summary-kv td {
            border: none;
            padding: 1px 4px;
            font-size: 9.3pt;
            vertical-align: top;
        }
        .summary-kv .kv-k {
            width: 235px;
            color: #222222;
            white-space: nowrap;
        }
        .sub-heading {
            font-family: "DejaVu Sans", sans-serif;
            font-size: 9pt;
            font-weight: bold;
            color: #222222;
            margin: 10px 0 4px 0;
            page-break-after: avoid;
        }
        .summary-kv .kv-c {
            width: 10px;
        }
        table.data-table {
            width: 100%;
            border-collapse: collapse;
            margin: 6px 0 12px 0;
            font-family: "DejaVu Sans", sans-serif;
            font-size: 8.4pt;
            line-height: 1.38;
        }
        table.data-table th,
        table.data-table td {
            border: 1px solid #666666;
            padding: 5px 6px;
            text-align: left;
            vertical-align: top;
        }
        table.data-table th {
            background: #f0f2ee;
            font-weight: bold;
            color: #111111;
        }
        table.data-table tr {
            page-break-inside: avoid;
        }
        .num {
            text-align: center;
            white-space: nowrap;
        }
        .nowrap {
            white-space: nowrap;
        }
        .muted {
            color: #555555;
            font-size: 8.6pt;
            margin: 3px 0 6px 0;
        }
        .notes-list {
            margin: 4px 0 10px 0;
            padding-left: 20px;
            font-size: 9.2pt;
        }
        .notes-list li {
            margin-bottom: 4px;
            text-align: justify;
        }
        .closing {
            text-indent: 28px;
            margin: 12px 0 18px 0;
            text-align: justify;
        }
        .sign-wrap {
            width: 100%;
            border-collapse: collapse;
            margin-top: 8px;
            page-break-inside: avoid;
        }
        .sign-wrap td {
            border: none;
            vertical-align: top;
        }
        .sign-box {
            width: 230px;
            text-align: center;
            font-size: 9.5pt;
        }
        .sign-space {
            height: 52px;
        }
        .footer-note {
            position: fixed;
            bottom: -14mm;
            left: 0;
            right: 0;
            text-align: center;
            font-family: "DejaVu Sans", sans-serif;
            font-size: 7.5pt;
            color: #555555;
            border-top: 0.5px solid #cccccc;
            padding-top: 4px;
        }
        .page-break {
            page-break-before: always;
        }
    </style>
</head>
<body>
    <div class="footer-note">
        Dokumen ini dihasilkan oleh sistem pemantauan Subdomain Guard · {{ $isPublic ? 'Ringkasan pemeriksaan publik' : 'Mode simulasi lokal (fixture)' }} · Dicetak {{ $printedWib->format('d/m/Y H.i') }} WIB ({{ $printedAt->toIso8601String() }} UTC).
    </div>

    {{-- KOP SURAT RESMI --}}
    <div class="kop">
        <p class="kop-instansi">Pemerintah Kabupaten Gresik</p>
        <p class="kop-dinas">Dinas Komunikasi dan Informatika</p>
        <p class="kop-sub">Laporan Pemantauan Keamanan &amp; Ketersediaan Subdomain Layanan Publik — Subdomain Guard</p>
        @if (! $isPublic)
            <div class="kop-fixture-banner">DOKUMEN SIMULASI LOKAL (FIXTURE) — BUKAN LAPORAN PEMERIKSAAN PUBLIK</div>
        @endif
    </div>
    <div class="kop-line-thin"></div>

    {{-- METADATA SURAT (2 KOLOM SEPERTI SURAT RESMI) --}}
    <table class="meta-grid">
        <tr>
            <td class="meta-label">Perihal</td>
            <td class="meta-colon">:</td>
            <td><strong>Laporan Hasil Pemantauan Subdomain Layanan Publik</strong></td>
            <td class="meta-date">Gresik, {{ $tanggalSurat }}</td>
        </tr>
        <tr>
            <td class="meta-label">Jenis Laporan</td>
            <td class="meta-colon">:</td>
            <td colspan="2">{{ $filter->reportTypeLabel() }}</td>
        </tr>
        <tr>
            <td class="meta-label">Periode</td>
            <td class="meta-colon">:</td>
            <td colspan="2">{{ $periodeText }} ({{ $filter->periodLabel() }} · {{ $filter->fromLocal }} s.d. {{ $filter->toLocal }} {{ \App\Reports\ReportFilter::TIMEZONE }})</td>
        </tr>
        <tr>
            <td class="meta-label">Cakupan Target</td>
            <td class="meta-colon">:</td>
            <td colspan="2">{{ $targetScopeText }}@if ($filter->includesJudol() && ($filter->category || $filter->reviewStatus)) · Filter: kategori {{ $filter->category ?? 'semua' }}, status {{ $filter->reviewStatus ?? 'semua' }}@endif</td>
        </tr>
        <tr>
            <td class="meta-label">Sifat Data</td>
            <td class="meta-colon">:</td>
            <td colspan="2">{{ $isPublic ? 'Ringkasan pemeriksaan publik (cakupan resmi terdaftar)' : 'Simulasi lokal / fixture (bukan pemeriksaan publik)' }}</td>
        </tr>
    </table>

    {{-- PARAGRAF PENGANTAR --}}
    <p class="intro">
        Dengan hormat, bersama ini disampaikan laporan hasil pemantauan layanan digital untuk periode
        <strong>{{ $periodeText }}</strong> pada cakupan <strong>{{ $targetScopeText }}</strong>.
        Seluruh aspek pemantauan dilaporkan secara terpisah agar mempermudah peninjauan serta koordinasi tindak lanjut oleh bidang terkait, dengan rincian sebagai berikut:
    </p>

    {{-- BAGIAN I: RINGKASAN HASIL PEMANTAUAN (BERNOMOR, RAMAH BACA) --}}
    <h2 class="section-title">I. Ringkasan Hasil Pemantauan</h2>
    <ol class="summary-list">
        @if ($filter->includesJudol())
            <li>
                <strong>Pemantauan Indikasi Konten Judi Online / SEO Spam</strong>
                <table class="summary-kv">
                    <tr><td class="kv-k">Total pemeriksaan berjalan/tercatat</td><td class="kv-c">:</td><td><strong>{{ $dataset['metrics']['scans'] }}</strong> pemeriksaan ({{ $dataset['metrics']['matching_scans'] }} pemeriksaan memuat kecocokan temuan)</td></tr>
                    <tr><td class="kv-k">Kasus temuan baru (unik)</td><td class="kv-c">:</td><td><strong>{{ $dataset['metrics']['new_findings'] }}</strong> temuan baru</td></tr>
                    <tr><td class="kv-k">Kemunculan ulang / Total kemunculan</td><td class="kv-c">:</td><td><strong>{{ $dataset['metrics']['repeat_occurrences'] }}</strong> kemunculan ulang dari total <strong>{{ $dataset['metrics']['occurrences'] }}</strong> Occurrence</td></tr>
                    <tr><td class="kv-k">Bukti halaman terhubung</td><td class="kv-c">:</td><td><strong>{{ $dataset['metrics']['evidence'] }}</strong> bukti tersimpan</td></tr>
                    @if ($dataset['review_statuses'] !== [])
                        <tr>
                            <td class="kv-k">Status tinjauan petugas</td>
                            <td class="kv-c">:</td>
                            <td>{{ collect($dataset['review_statuses'])->map(fn (array $r): string => $reviewLabel($r['status']).': '.$r['count'])->implode('; ') }}</td>
                        </tr>
                    @endif
                </table>
            </li>
        @endif

        @if ($filter->includesAvailability())
            <li>
                <strong>Pemeriksaan Ketersediaan Akses Website</strong> <span class="muted">(terpisah dari indikasi judi online)</span>
                <table class="summary-kv">
                    <tr><td class="kv-k">Total pengecekan tercatat</td><td class="kv-c">:</td><td><strong>{{ $healthSummary['availability']['total'] }}</strong> kali pemeriksaan</td></tr>
                    <tr>
                        <td class="kv-k">Rincian hasil</td>
                        <td class="kv-c">:</td>
                        <td>
                            @if ($healthSummary['availability']['by_classification'] !== [])
                                {{ collect($healthSummary['availability']['by_classification'])->map(fn (array $row): string => $row['label'].': '.$row['count'])->implode('; ') }}
                            @else
                                Belum ada pemeriksaan ketersediaan akses pada periode ini.
                            @endif
                        </td>
                    </tr>
                </table>
            </li>
        @endif

        @if ($filter->includesCertificate())
            <li>
                <strong>Pemeriksaan Sertifikat SSL/TLS</strong> <span class="muted">(terpisah dari indikasi judi online)</span>
                <table class="summary-kv">
                    <tr><td class="kv-k">Total pengecekan tercatat</td><td class="kv-c">:</td><td><strong>{{ $healthSummary['certificate']['total'] }}</strong> kali pemeriksaan</td></tr>
                    <tr>
                        <td class="kv-k">Rincian hasil</td>
                        <td class="kv-c">:</td>
                        <td>
                            @if ($healthSummary['certificate']['by_classification'] !== [])
                                {{ collect($healthSummary['certificate']['by_classification'])->map(fn (array $row): string => $row['label'].': '.$row['count'])->implode('; ') }}
                            @else
                                Belum ada pemeriksaan sertifikat SSL/TLS pada periode ini.
                            @endif
                        </td>
                    </tr>
                </table>
            </li>
        @endif
    </ol>

    {{-- BAGIAN II: REKAPITULASI HARIAN (1 TABEL RINGKAS) --}}
    <h2 class="section-title">II. Rekapitulasi Harian (WIB)</h2>
    @if ($dailyRecap === [])
        <p class="muted">Tidak ada aktivitas pemeriksaan atau temuan pada rentang tanggal ini.</p>
    @else
        <table class="data-table">
            <thead>
                <tr>
                    <th class="nowrap">Tanggal</th>
                    @if ($filter->includesJudol())
                        <th class="num">Pemeriksaan</th>
                        <th class="num">Temuan Baru</th>
                        <th class="num">Muncul Ulang</th>
                    @endif
                    @if ($filter->includesAvailability())
                        <th>Ketersediaan Akses</th>
                    @endif
                    @if ($filter->includesCertificate())
                        <th>Sertifikat SSL/TLS</th>
                    @endif
                </tr>
            </thead>
            <tbody>
                @foreach ($dailyRecap as $day)
                    @php
                        $availParts = [];
                        if ($day['availability_by_classification']['responding'] > 0) { $availParts[] = 'Merespons: '.$day['availability_by_classification']['responding']; }
                        if ($day['availability_by_classification']['responding_with_error'] > 0) { $availParts[] = 'Error/dibatasi: '.$day['availability_by_classification']['responding_with_error']; }
                        if ($day['availability_by_classification']['unreachable_from_probe'] > 0) { $availParts[] = 'Tidak terjangkau: '.$day['availability_by_classification']['unreachable_from_probe']; }
                        if ($day['availability_by_classification']['inconclusive'] > 0) { $availParts[] = 'Belum pasti: '.$day['availability_by_classification']['inconclusive']; }

                        $certParts = [];
                        if ($day['certificate_by_classification']['valid'] > 0) { $certParts[] = 'Valid: '.$day['certificate_by_classification']['valid']; }
                        if ($day['certificate_by_classification']['expiring_soon'] > 0) { $certParts[] = 'Segera berakhir: '.$day['certificate_by_classification']['expiring_soon']; }
                        if ($day['certificate_by_classification']['invalid'] > 0) { $certParts[] = 'Tidak valid: '.$day['certificate_by_classification']['invalid']; }
                        if ($day['certificate_by_classification']['inconclusive'] > 0) { $certParts[] = 'Belum pasti: '.$day['certificate_by_classification']['inconclusive']; }
                    @endphp
                    <tr>
                        <td class="nowrap">{{ $formatTanggalId($day['date']) }}</td>
                        @if ($filter->includesJudol())
                            <td class="num">{{ $day['scans'] }}</td>
                            <td class="num">{{ $day['new_findings'] }}</td>
                            <td class="num">{{ $day['repeat_occurrences'] }}</td>
                        @endif
                        @if ($filter->includesAvailability())
                            <td>{{ $day['availability_total'] > 0 ? $day['availability_total'].' cek ('.implode(', ', $availParts).')' : 'Tidak ada cek' }}</td>
                        @endif
                        @if ($filter->includesCertificate())
                            <td>{{ $day['certificate_total'] > 0 ? $day['certificate_total'].' cek ('.implode(', ', $certParts).')' : 'Tidak ada cek' }}</td>
                        @endif
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif

    {{-- BAGIAN III: RINCIAN TEMUAN & PEMERIKSAAN (RINGKAS & TERPADU PER JENIS) --}}
    <h2 class="section-title">III. Rincian Temuan dan Pemeriksaan</h2>

    @if ($filter->includesJudol())
        <p class="sub-heading">A. Indikasi Konten Judi Online / SEO Spam (Occurrence &amp; Bukti Tersimpan)</p>
        @if ($dataset['occurrences']->isEmpty() && $dataset['findings']->isEmpty())
            <p class="muted">Tidak ada temuan maupun kemunculan indikasi konten mencurigakan pada periode ini.</p>
        @else
            <table class="data-table">
                <thead>
                    <tr>
                        <th class="num">No.</th>
                        <th>Subdomain &amp; Waktu (WIB)</th>
                        <th>Jenis &amp; Kategori</th>
                        <th>Status Tinjauan</th>
                        <th>Ringkasan Bukti Tersanitasi</th>
                    </tr>
                </thead>
                <tbody>
                    @if ($dataset['occurrences']->isNotEmpty())
                        @foreach ($dataset['occurrences'] as $occ)
                            @php
                                $obs = $occ->observation;
                                $isRepeat = $isRepeatMap[(int) $occ->id] ?? false;
                                $scanWib = $occ->scan?->started_at?->copy()->timezone(\App\Reports\ReportFilter::TIMEZONE)->format('d/m/Y H.i').' WIB';
                                $snippet = $obs?->selected_text_snippet ?: ($occ->evidence_snippet ?: 'Tidak tersedia');
                            @endphp
                            <tr>
                                <td class="num">{{ $loop->iteration }}</td>
                                <td>
                                    <strong>{{ $occ->finding?->target?->host ?? 'Tidak tersedia' }}</strong><br>
                                    <span style="color:#555;">{{ $scanWib }} · Scan #{{ $occ->scan_id }}</span>
                                </td>
                                <td>
                                    <strong>{{ $isRepeat ? 'Kemunculan ulang' : 'Temuan baru' }}</strong><br>
                                    {{ $occ->finding?->category ?? '-' }} ({{ $severityLabel($occ->finding?->severity) }})
                                </td>
                                <td>
                                    {{ $reviewLabel($occ->finding?->review_status) }}<br>
                                    <span style="color:#555;">{{ $identityLabel($obs?->identity) }}</span>
                                </td>
                                <td>
                                    @if ($obs && $obs->html_title)
                                        <strong>{{ \Illuminate\Support\Str::limit($obs->html_title, 90) }}</strong><br>
                                    @endif
                                    {{ \Illuminate\Support\Str::limit($snippet, 190) }}
                                </td>
                            </tr>
                        @endforeach
                    @else
                        @foreach ($dataset['findings'] as $finding)
                            <tr>
                                <td class="num">{{ $loop->iteration }}</td>
                                <td>
                                    <strong>{{ $finding->target?->host ?? 'Tidak tersedia' }}</strong><br>
                                    <span style="color:#555;">{{ $finding->first_seen_at?->copy()->timezone(\App\Reports\ReportFilter::TIMEZONE)->format('d/m/Y H.i') }} WIB</span>
                                </td>
                                <td>
                                    <strong>Temuan baru</strong><br>
                                    {{ $finding->category }} ({{ $severityLabel($finding->severity) }})
                                </td>
                                <td>{{ $reviewLabel($finding->review_status) }}</td>
                                <td>Tidak terhubung dengan bukti observasi pada periode ini.</td>
                            </tr>
                        @endforeach
                    @endif
                </tbody>
            </table>
            @if ($dataset['metrics']['evidence'] === 0)
                <p class="muted">Catatan: Tidak ada evidence terhubung untuk kemunculan pada filter ini.</p>
            @endif
        @endif
    @endif

    @if ($filter->includesAvailability())
        <p class="sub-heading">{{ $filter->includesJudol() ? 'B.' : 'A.' }} Pemeriksaan Ketersediaan Akses Website</p>
        @if ($dataset['availability_checks']->isEmpty())
            <p class="muted">Tidak ada pemeriksaan ketersediaan akses pada periode ini.</p>
        @else
            <table class="data-table">
                <thead>
                    <tr>
                        <th class="num">No.</th>
                        <th>Waktu (WIB)</th>
                        <th>Alamat Layanan</th>
                        <th>Hasil Pemeriksaan</th>
                        <th>Keterangan</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($dataset['availability_checks'] as $chk)
                        <tr>
                            <td class="num">{{ $loop->iteration }}</td>
                            <td class="nowrap">{{ ($chk->finished_at ?? $chk->created_at)?->copy()->timezone(\App\Reports\ReportFilter::TIMEZONE)->format('d/m/Y H.i') }} WIB</td>
                            <td>{{ $chk->target_url }}</td>
                            <td>
                                <strong>{{ \App\Reports\ScanReportQuery::availabilityClassificationLabel($chk->classification) }}</strong><br>
                                <span style="color:#555;">{{ $chk->http_status !== null ? 'HTTP '.$chk->http_status : $errorLabel($chk->error_type) }} · {{ $chk->attempt_count }}/{{ $chk->max_attempts }} percobaan</span>
                            </td>
                            <td>{{ $chk->reason ?: $chk->in_app_notice ?: 'Tidak ada catatan tambahan.' }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    @endif

    @if ($filter->includesCertificate())
        @php
            $sslPrefix = ($filter->includesJudol() && $filter->includesAvailability()) ? 'C.' : (($filter->includesJudol() || $filter->includesAvailability()) ? 'B.' : 'A.');
        @endphp
        <p class="sub-heading">{{ $sslPrefix }} Pemeriksaan Sertifikat SSL/TLS</p>
        @if ($dataset['certificate_checks']->isEmpty())
            <p class="muted">Tidak ada pemeriksaan sertifikat SSL/TLS pada periode ini.</p>
        @else
            <table class="data-table">
                <thead>
                    <tr>
                        <th class="num">No.</th>
                        <th>Waktu (WIB)</th>
                        <th>Hostname</th>
                        <th>Kondisi Sertifikat</th>
                        <th>Masa Berlaku &amp; Keterangan</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($dataset['certificate_checks'] as $cert)
                        <tr>
                            <td class="num">{{ $loop->iteration }}</td>
                            <td class="nowrap">{{ ($cert->checked_at ?? $cert->finished_at ?? $cert->created_at)?->copy()->timezone(\App\Reports\ReportFilter::TIMEZONE)->format('d/m/Y H.i') }} WIB</td>
                            <td>{{ $cert->host_snapshot }}</td>
                            <td>
                                <strong>{{ \App\Reports\ScanReportQuery::certificateClassificationLabel($cert->classification) }}</strong>
                                @if ($cert->days_remaining !== null)
                                    <br><span style="color:#555;">{{ $cert->days_remaining < 0 ? 'Kedaluwarsa '.abs($cert->days_remaining).' hari lalu' : 'Sisa '.$cert->days_remaining.' hari' }}</span>
                                @endif
                            </td>
                            <td>
                                @if ($cert->valid_to)
                                    Berlaku s.d. {{ $cert->valid_to->copy()->timezone(\App\Reports\ReportFilter::TIMEZONE)->format('d/m/Y') }} ·
                                @endif
                                Hostname: {{ $cert->hostname_matches === true ? 'Cocok' : ($cert->hostname_matches === false ? 'Tidak cocok' : 'Belum pasti') }},
                                Rantai: {{ $cert->chain_valid === true ? 'Valid' : ($cert->chain_valid === false ? 'Tidak valid' : 'Belum pasti') }}.
                                @if ($cert->reason)
                                    <br><span style="color:#444;">{{ $cert->reason }}</span>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    @endif

    {{-- CATATAN & BATAS PEMERIKSAAN (SEPERTI POIN 1-3 SURAT RESMI) --}}
    <h2 class="section-title">IV. Catatan dan Batasan Pemeriksaan</h2>
    <ol class="notes-list">
        <li>
            @if ($isPublic)
                Laporan ini merupakan ringkasan pemeriksaan publik berdasarkan data tersimpan pada halaman terdaftar saat pengecekan dilakukan; hasil <em>tidak ada indikasi judol</em> hanya berlaku pada halaman yang diperiksa, bukan klaim aman untuk halaman lain yang tidak di-scan.
            @else
                Laporan ini bersumber dari data simulasi lokal (fixture) untuk keperluan pengujian dan bukan merupakan hasil pemeriksaan layanan publik.
            @endif
        </li>
        <li>
            Pemeriksaan <strong>Ketersediaan akses</strong> dan <strong>Sertifikat SSL/TLS</strong> merupakan catatan teknis terpisah, bukan temuan judi online, bukan vonis situs tidak aktif (<em>down</em>), dan bukan insiden terkonfirmasi sebelum diverifikasi oleh bidang terkait.
        </li>
        <li>
            Batas cetak laporan: {{ config('reports.pdf_render_limits.findings') }} findings / {{ config('reports.pdf_render_limits.occurrences') }} occurrences / {{ config('reports.pdf_render_limits.evidence') }} evidence (batas dataset {{ config('reports.limits.findings') }} / {{ config('reports.limits.occurrences') }}). Data yang melebihi batas ditolak secara utuh, bukan dipotong.
        </li>
    </ol>

    {{-- PENUTUP & PENGESAHAN --}}
    <p class="closing">
        Demikian laporan hasil pemantauan ini disampaikan untuk dapat digunakan sebagai bahan evaluasi dan tindak lanjut sebagaimana mestinya.
    </p>

    <table class="sign-wrap">
        <tr>
            <td></td>
            <td class="sign-box">
                Gresik, {{ $tanggalSurat }}<br>
                Petugas Pemantauan,<br>
                <div class="sign-space"></div>
                <strong>( __________________________ )</strong><br>
                Operator Subdomain Guard
            </td>
        </tr>
    </table>
</body>
</html>
