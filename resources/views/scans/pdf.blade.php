<!doctype html>
@php
    $bulanId = [
        1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April',
        5 => 'Mei', 6 => 'Juni', 7 => 'Juli', 8 => 'Agustus',
        9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember',
    ];
    $printedWib = $printedAt->copy()->timezone('Asia/Jakarta');
    $tanggalSurat = $printedWib->day.' '.($bulanId[$printedWib->month] ?? $printedWib->format('M')).' '.$printedWib->year;

    $procStatusLabel = static fn (string $st): string => match ($st) {
        'queued' => 'Dalam antrean',
        'running' => 'Sedang berjalan',
        'completed' => 'Selesai',
        'partial' => 'Parsial',
        'failed' => 'Gagal',
        'cancelled' => 'Dibatalkan',
        default => $st,
    };
    $triggerLabel = static fn (string $tr): string => match ($tr) {
        'scheduled' => 'Jadwal otomatis harian',
        'manual' => 'Pemeriksaan manual operator',
        default => $tr,
    };
    $identityLabel = static fn (?string $id): string => match ($id) {
        'regular_user' => 'Pengunjung biasa',
        'bot_simulated' => 'Bot simulasi',
        default => $id ?: 'Tidak tersedia',
    };
    $analysisLabel = static fn (?string $st): string => match ($st) {
        'suspicious_content' => 'Indikasi konten mencurigakan',
        'no_signal' => 'Tidak ada indikasi judol pada halaman ini',
        'inconclusive' => 'Belum pasti (tidak konklusif)',
        default => $st ?: 'Belum dianalisis',
    };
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
@endphp
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>Bukti Pemeriksaan Scan #{{ $scan['id'] }} — Subdomain Guard</title>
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
            font-size: 9.6pt;
        }
        .meta-label { width: 120px; }
        .meta-colon { width: 12px; text-align: center; }
        .meta-date { text-align: right; white-space: nowrap; }
        .intro {
            text-align: justify;
            text-indent: 28px;
            margin: 8px 0 12px 0;
        }
        h2.section-title {
            font-family: "DejaVu Sans", sans-serif;
            font-size: 10.4pt;
            font-weight: bold;
            margin: 13px 0 6px 0;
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
            font-size: 9.2pt;
            vertical-align: top;
        }
        .summary-kv .kv-k { width: 205px; color: #222222; white-space: nowrap; }
        .summary-kv .kv-c { width: 10px; }
        table.data-table {
            width: 100%;
            border-collapse: collapse;
            margin: 6px 0 10px 0;
            font-family: "DejaVu Sans", sans-serif;
            font-size: 8.3pt;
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
        }
        table.data-table tr { page-break-inside: avoid; }
        .muted { color: #555555; font-size: 8.6pt; margin: 3px 0 6px 0; }
        .notes-list { margin: 4px 0 10px 0; padding-left: 20px; font-size: 9.1pt; }
        .notes-list li { margin-bottom: 4px; text-align: justify; }
        .closing { text-indent: 28px; margin: 12px 0 16px 0; text-align: justify; }
        .sign-wrap { width: 100%; border-collapse: collapse; margin-top: 8px; page-break-inside: avoid; }
        .sign-wrap td { border: none; vertical-align: top; }
        .sign-box { width: 230px; text-align: center; font-size: 9.5pt; }
        .sign-space { height: 50px; }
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
    </style>
</head>
<body>
    <div class="footer-note">
        Dokumen bukti pemeriksaan tunggal dari Subdomain Guard · {{ $isPublicDataset ? 'Dataset publik resmi' : 'Mode simulasi lokal (fixture)' }} · Dicetak {{ $printedWib->format('d/m/Y H.i') }} WIB.
    </div>

    <div class="kop">
        <p class="kop-instansi">Pemerintah Kabupaten Gresik</p>
        <p class="kop-dinas">Dinas Komunikasi dan Informatika</p>
        <p class="kop-sub">Laporan Bukti Pemeriksaan Subdomain Layanan Publik — Subdomain Guard</p>
        @if (! $isPublicDataset)
            <div class="kop-fixture-banner">DOKUMEN SIMULASI LOKAL (FIXTURE) — BUKAN PEMERIKSAAN PUBLIK</div>
        @endif
    </div>
    <div class="kop-line-thin"></div>

    <table class="meta-grid">
        <tr>
            <td class="meta-label">Perihal</td>
            <td class="meta-colon">:</td>
            <td><strong>Laporan Bukti Pemeriksaan Scan #{{ $scan['id'] }}</strong></td>
            <td class="meta-date">Gresik, {{ $tanggalSurat }}</td>
        </tr>
        <tr>
            <td class="meta-label">Subdomain</td>
            <td class="meta-colon">:</td>
            <td colspan="2"><strong>{{ $scan['target_host'] }}</strong> ({{ $scan['target_label'] }})</td>
        </tr>
        <tr>
            <td class="meta-label">Alamat Diperiksa</td>
            <td class="meta-colon">:</td>
            <td colspan="2">{{ $scan['target_url'] ?: 'https://'.$scan['target_host'].$scan['target_path'] }}</td>
        </tr>
        <tr>
            <td class="meta-label">Waktu &amp; Pemicu</td>
            <td class="meta-colon">:</td>
            <td colspan="2">{{ $scan['started_at'] ?? 'Belum dimulai' }} s.d. {{ $scan['finished_at'] ?? 'Belum selesai' }} · {{ $triggerLabel((string) $scan['trigger']) }} ({{ $procStatusLabel((string) $scan['status']) }})</td>
        </tr>
        <tr>
            <td class="meta-label">Sifat Data</td>
            <td class="meta-colon">:</td>
            <td colspan="2">{{ $isPublicDataset ? 'Data pemeriksaan publik (cakupan resmi terdaftar)' : 'Simulasi lokal / fixture (bukan pemeriksaan publik)' }}</td>
        </tr>
    </table>

    <p class="intro">
        Dengan hormat, bersama ini disampaikan rincian bukti tersimpan untuk hasil pemeriksaan tunggal <strong>Scan #{{ $scan['id'] }}</strong> pada layanan <strong>{{ $scan['target_host'] }}</strong>. Seluruh aspek pemeriksaan dicatat secara terpisah sebagai bahan verifikasi dan tindak lanjut petugas terkait:
    </p>

    <h2 class="section-title">I. Ringkasan Hasil Pemeriksaan Terpisah</h2>
    <ol class="summary-list">
        <li>
            <strong>Indikasi Konten Judi Online / SEO Spam</strong>
            <table class="summary-kv">
                <tr><td class="kv-k">Hasil analisis konten</td><td class="kv-c">:</td><td><strong>{{ $judolSummaryLabel }}</strong></td></tr>
                <tr><td class="kv-k">Status proses &amp; jumlah bukti</td><td class="kv-c">:</td><td>{{ $procStatusLabel((string) $scan['status']) }} · {{ count($observations) }} observasi identitas · {{ count($occurrences) }} temuan terhubung</td></tr>
                @if ($scan['failure_reason'])
                    <tr><td class="kv-k">Catatan proses</td><td class="kv-c">:</td><td>{{ $scan['failure_reason'] }}</td></tr>
                @endif
            </table>
        </li>
        @if ($isUnifiedScan)
            <li>
                <strong>Pemeriksaan Ketersediaan Akses</strong> <span class="muted">(terpisah dari indikasi judi online)</span>
                <table class="summary-kv">
                    @if ($linkedAvailability)
                        <tr><td class="kv-k">Hasil klasifikasi</td><td class="kv-c">:</td><td><strong>{{ \App\Reports\ScanReportQuery::availabilityClassificationLabel($linkedAvailability->classification) }}</strong> ({{ $linkedAvailability->http_status !== null ? 'HTTP '.$linkedAvailability->http_status : ($linkedAvailability->error_type ?: 'Koneksi') }} · {{ $linkedAvailability->attempt_count }}/{{ $linkedAvailability->max_attempts }} percobaan)</td></tr>
                        @if ($linkedAvailability->reason)
                            <tr><td class="kv-k">Keterangan</td><td class="kv-c">:</td><td>{{ $linkedAvailability->reason }}</td></tr>
                        @endif
                    @else
                        <tr><td class="kv-k">Status</td><td class="kv-c">:</td><td>Tidak ada catatan pemeriksaan ketersediaan akses yang terhubung ke scan ini.</td></tr>
                    @endif
                </table>
            </li>
            <li>
                <strong>Pemeriksaan Sertifikat SSL/TLS</strong> <span class="muted">(terpisah dari indikasi judi online)</span>
                <table class="summary-kv">
                    @if ($linkedCertificate)
                        <tr>
                            <td class="kv-k">Kondisi sertifikat</td>
                            <td class="kv-c">:</td>
                            <td>
                                <strong>{{ \App\Reports\ScanReportQuery::certificateClassificationLabel($linkedCertificate->classification) }}</strong>
                                @if ($linkedCertificate->days_remaining !== null)
                                    ({{ $linkedCertificate->days_remaining < 0 ? 'kedaluwarsa '.abs($linkedCertificate->days_remaining).' hari lalu' : 'sisa '.$linkedCertificate->days_remaining.' hari' }})
                                @endif
                            </td>
                        </tr>
                        <tr>
                            <td class="kv-k">Kecocokan Host &amp; Rantai</td>
                            <td class="kv-c">:</td>
                            <td>
                                Hostname: {{ $linkedCertificate->hostname_matches === true ? 'Cocok' : ($linkedCertificate->hostname_matches === false ? 'Tidak cocok' : 'Belum pasti') }} ·
                                Rantai: {{ $linkedCertificate->chain_valid === true ? 'Valid' : ($linkedCertificate->chain_valid === false ? 'Tidak valid' : 'Belum pasti') }}
                            </td>
                        </tr>
                        @if ($linkedCertificate->reason)
                            <tr><td class="kv-k">Keterangan</td><td class="kv-c">:</td><td>{{ $linkedCertificate->reason }}</td></tr>
                        @endif
                    @else
                        <tr><td class="kv-k">Status</td><td class="kv-c">:</td><td>Tidak ada catatan pemeriksaan sertifikat SSL/TLS yang terhubung ke scan ini.</td></tr>
                    @endif
                </table>
            </li>
        @endif
    </ol>

    <div style="page-break-inside: avoid;">
    <h2 class="section-title">II. Perbandingan Antar-Identitas dan Bukti Tersanitasi</h2>
    <p class="muted">
        <strong>Perbandingan (non-vonis):</strong> {{ $comparison['label'] }} — {{ $comparison['summary'] }}
    </p>
    @if ($observations->isNotEmpty())
        <table class="data-table">
            <thead>
                <tr>
                    <th style="width:110px;">Identitas</th>
                    <th style="width:95px;">HTTP &amp; Durasi</th>
                    <th style="width:130px;">Hasil Analisis</th>
                    <th>Judul &amp; Cuplikan Halaman Tersanitasi</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($observations as $obs)
                    <tr>
                        <td>
                            <strong>{{ $identityLabel($obs['identity']) }}</strong><br>
                            <span style="color:#555;">{{ $obs['request_time'] ?? '-' }}</span>
                        </td>
                        <td>
                            {{ $obs['response_status'] !== null ? 'HTTP '.$obs['response_status'] : ($obs['error_type'] ?: 'Tidak ada') }}<br>
                            <span style="color:#555;">{{ $obs['duration_ms'] !== null ? $obs['duration_ms'].' ms' : '-' }}</span>
                        </td>
                        <td>
                            <strong>{{ $analysisLabel($obs['analysis_status']) }}</strong><br>
                            <span style="color:#555;">{{ $obs['analysis_reason'] ?? '-' }}</span>
                        </td>
                        <td>
                            @if ($obs['html_title'])
                                <strong>{{ \Illuminate\Support\Str::limit((string) $obs['html_title'], 120) }}</strong><br>
                            @endif
                            {{ \Illuminate\Support\Str::limit((string) ($obs['selected_text_snippet'] ?? 'Tidak tersedia'), 320) }}
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @else
        <p class="muted">Belum ada bukti observasi yang tersimpan pada scan ini.</p>
    @endif
    </div>

    <h2 class="section-title">III. Temuan Terhubung dan Riwayat Tinjauan Petugas</h2>
    @if ($occurrences->isNotEmpty())
        <table class="data-table">
            <thead>
                <tr>
                    <th style="width:120px;">Kategori &amp; Tingkat</th>
                    <th style="width:110px;">Status Tinjauan</th>
                    <th>Cuplikan Bukti &amp; Catatan Tinjauan</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($occurrences as $occ)
                    <tr>
                        <td>
                            <strong>{{ $occ['category'] ?? '-' }}</strong><br>
                            <span style="color:#555;">Tingkat: {{ $severityLabel($occ['severity']) }}</span>
                        </td>
                        <td><strong>{{ $reviewLabel($occ['review_status']) }}</strong></td>
                        <td>
                            {{ \Illuminate\Support\Str::limit((string) ($occ['evidence_snippet'] ?? 'Tidak tersedia'), 260) }}
                            @if ($occ['review_events'] !== [])
                                <div style="margin-top:4px; padding-top:4px; border-top:0.5px dashed #aaa; color:#333;">
                                    <strong>Riwayat tinjauan:</strong>
                                    @foreach ($occ['review_events'] as $ev)
                                        <br>• {{ $reviewLabel($ev['from_status']) }} → {{ $reviewLabel($ev['to_status']) }} ({{ $ev['created_at'] ?? '-' }}): {{ $ev['note'] }}
                                    @endforeach
                                </div>
                            @endif
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @else
        <p class="muted">Tidak ada temuan indikasi judi online yang terhubung pada scan ini.</p>
    @endif

    <h2 class="section-title">IV. Catatan dan Batasan Pemeriksaan</h2>
    <ol class="notes-list">
        <li>Pemeriksaan hanya mencatat kondisi halaman exact yang diperiksa pada waktu scan. Hasil <em>tidak ada indikasi judol</em> hanya berlaku untuk halaman tersebut, bukan klaim aman untuk seluruh halaman lain dalam subdomain yang tidak diperiksa.</li>
        <li>Simulasi User-Agent bot bukan merupakan crawler mesin pencari asli. Perbedaan respons antar-identitas merupakan petunjuk tinjauan, bukan vonis otomatis.</li>
        <li>Hasil pemeriksaan <strong>Ketersediaan Akses</strong> dan <strong>Sertifikat SSL/TLS</strong> dicatat terpisah dan bukan merupakan temuan judi online maupun vonis situs tidak aktif (<em>down</em>).</li>
    </ol>

    <p class="closing">
        Demikian laporan bukti pemeriksaan ini dibuat untuk dipergunakan sebagaimana mestinya dalam proses verifikasi dan tindak lanjut.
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
