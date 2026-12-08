<!doctype html>
@php
    $isPublic = ($dataset['dataset_mode'] ?? 'fixture') === 'public';
    $healthSummary = $dataset['health_summary'] ?? [
        'availability' => ['total' => 0, 'by_classification' => []],
        'certificate' => ['total' => 0, 'by_classification' => []],
    ];
    $dailyRecap = $dataset['daily_recap'] ?? [];
    $isRepeatMap = $dataset['occurrence_is_repeat'] ?? [];
@endphp
<html lang="id"><head><meta charset="utf-8"><title>Laporan scan</title><style>body{font-family:DejaVu Sans,sans-serif;font-size:10px;color:#111}h1{font-size:18px}h2{font-size:13px;margin-top:16px}table{border-collapse:collapse;width:100%;margin-top:6px}th,td{border:1px solid #888;padding:4px;text-align:left;vertical-align:top}th{background:#eee}.meta{margin:2px 0}.muted{color:#555}</style></head><body>
<h1>Laporan scan</h1>
<p class="meta">Mode dataset: {{ $isPublic ? 'Publik (cakupan resmi terdaftar)' : 'Fixture / simulasi lokal' }}</p>
<p class="meta">Mode periode: {{ $filter->periodLabel() }} · Periode: {{ $filter->fromLocal }} sampai {{ $filter->toLocal }} ({{ \App\Reports\ReportFilter::TIMEZONE }})</p>
<p class="meta">Jenis laporan: {{ $filter->reportTypeLabel() }}</p>
<p class="meta">Dicetak: {{ $printedAt->toIso8601String() }} UTC</p>
<p class="meta">Target ID: {{ $filter->targetIds === [] ? 'Semua target' : implode(', ', $filter->targetIds) }}</p>
@if ($filter->includesJudol())
<p class="meta">Kategori: {{ $filter->category ?? 'Semua kategori' }}</p>
<p class="meta">Status review: {{ $filter->reviewStatus ?? 'Semua status' }}</p>
@endif
@if ($isPublic)
<p class="meta">Catatan: Ringkasan pemeriksaan publik berdasarkan data tersimpan pada halaman exact terdaftar. Status no_signal tidak berarti seluruh subdomain bebas injeksi pada path lain. Pemeriksaan Ketersediaan Akses dan Sertifikat SSL/TLS terpisah dari indikasi judol serta bukan vonis situs down atau insiden terkonfirmasi.</p>
@else
<p class="meta">Catatan: data fixture/simulasi lokal; bukan klaim pemeriksaan publik. Pemeriksaan crawler hanya melihat beranda saat diperiksa; status no_signal tidak berarti seluruh subdomain bersih. Pemeriksaan Ketersediaan Akses dan Sertifikat SSL/TLS terpisah dari indikasi judol.</p>
@endif
<p class="meta">Batas dataset: {{ config('reports.limits.findings') }} findings / {{ config('reports.limits.occurrences') }} occurrences. Batas renderer: {{ config('reports.pdf_render_limits.findings') }} findings / {{ config('reports.pdf_render_limits.occurrences') }} occurrences / {{ config('reports.pdf_render_limits.evidence') }} evidence. Dataset yang melewati batas ditolak, bukan dipotong.</p>

@if ($filter->includesJudol())
<h2>Ringkasan indikasi judol &amp; scan</h2><table><tbody>
<tr><th>Total scan</th><td>{{ $dataset['metrics']['scans'] }}</td></tr>
<tr><th>Scan dengan finding cocok</th><td>{{ $dataset['metrics']['matching_scans'] }}</td></tr>
<tr><th>Temuan baru</th><td>{{ $dataset['metrics']['new_findings'] }}</td></tr>
<tr><th>Kemunculan ulang</th><td>{{ $dataset['metrics']['repeat_occurrences'] }}</td></tr>
<tr><th>Occurrence</th><td>{{ $dataset['metrics']['occurrences'] }}</td></tr>
<tr><th>Evidence terhubung</th><td>{{ $dataset['metrics']['evidence'] }}</td></tr>
</tbody></table>
@endif

@if ($filter->includesAvailability() || $filter->includesCertificate())
<h2>Ringkasan kesehatan layanan (terpisah dari judol)</h2>
<table><thead><tr><th>Modul</th><th>Total cek selesai/gagal</th><th>Rincian klasifikasi</th></tr></thead><tbody>
@if ($filter->includesAvailability())
<tr>
    <td>Ketersediaan akses</td>
    <td>{{ $healthSummary['availability']['total'] }}</td>
    <td>@if ($healthSummary['availability']['by_classification'] !== []){{ collect($healthSummary['availability']['by_classification'])->map(fn (array $row): string => $row['label'].': '.$row['count'])->implode(' · ') }}@else Tidak ada pemeriksaan ketersediaan akses pada periode ini. @endif</td>
</tr>
@endif
@if ($filter->includesCertificate())
<tr>
    <td>Sertifikat SSL/TLS</td>
    <td>{{ $healthSummary['certificate']['total'] }}</td>
    <td>@if ($healthSummary['certificate']['by_classification'] !== []){{ collect($healthSummary['certificate']['by_classification'])->map(fn (array $row): string => $row['label'].': '.$row['count'])->implode(' · ') }}@else Tidak ada pemeriksaan sertifikat SSL/TLS pada periode ini. @endif</td>
</tr>
@endif
</tbody></table>
@endif

<h2>Rekap Harian (WIB)</h2>
<table><thead><tr>
    <th>Tanggal</th>
    @if ($filter->includesJudol())<th>Scan</th><th>Temuan baru</th><th>Kemunculan ulang</th><th>Evidence</th>@endif
    @if ($filter->includesAvailability())<th>Cek Akses</th>@endif
    @if ($filter->includesCertificate())<th>Cek SSL/TLS</th>@endif
</tr></thead><tbody>
@forelse ($dailyRecap as $day)
<tr>
    <td>{{ $day['date'] }}</td>
    @if ($filter->includesJudol())<td>{{ $day['scans'] }}</td><td>{{ $day['new_findings'] }}</td><td>{{ $day['repeat_occurrences'] }}</td><td>{{ $day['evidence'] }}</td>@endif
    @if ($filter->includesAvailability())<td>{{ $day['availability_total'] }} (Merespons: {{ $day['availability_by_classification']['responding'] }}, Error: {{ $day['availability_by_classification']['responding_with_error'] }}, Tidak terjangkau: {{ $day['availability_by_classification']['unreachable_from_probe'] }}, Belum pasti: {{ $day['availability_by_classification']['inconclusive'] }})</td>@endif
    @if ($filter->includesCertificate())<td>{{ $day['certificate_total'] }} (Valid: {{ $day['certificate_by_classification']['valid'] }}, Segera habis: {{ $day['certificate_by_classification']['expiring_soon'] }}, Tidak valid: {{ $day['certificate_by_classification']['invalid'] }}, Belum pasti: {{ $day['certificate_by_classification']['inconclusive'] }})</td>@endif
</tr>
@empty
<tr><td colspan="7">Tidak ada aktivitas pemeriksaan atau temuan pada periode ini.</td></tr>
@endforelse
</tbody></table>

@if ($filter->includesJudol())
<h2>Lifecycle scan</h2><table><thead><tr><th>Status</th><th>Trigger</th><th>Jumlah</th></tr></thead><tbody>@forelse ($dataset['scan_lifecycle'] as $row)<tr><td>{{ $row['status'] }}</td><td>{{ $row['trigger'] }}</td><td>{{ $row['count'] }}</td></tr>@empty<tr><td colspan="3">Tidak ada scan pada filter ini.</td></tr>@endforelse</tbody></table>
<h2>Ringkasan audit review</h2><table><thead><tr><th>Status review saat ini</th><th>Temuan baru</th></tr></thead><tbody>@forelse ($dataset['review_statuses'] as $row)<tr><td>{{ $row['status'] }}</td><td>{{ $row['count'] }}</td></tr>@empty<tr><td colspan="2">Tidak ada temuan baru pada filter ini.</td></tr>@endforelse</tbody></table>
<h2>Temuan baru</h2><table><thead><tr><th>ID</th><th>Target</th><th>Kategori</th><th>Severity</th><th>Review</th><th>First seen UTC</th></tr></thead><tbody>@forelse ($dataset['findings'] as $finding)<tr><td>{{ $finding->id }}</td><td>{{ $finding->target?->host ?? 'Tidak tersedia' }}</td><td>{{ $finding->category }}</td><td>{{ $finding->severity }}</td><td>{{ $finding->review_status }}</td><td>{{ $finding->first_seen_at?->utc()->toIso8601String() }}</td></tr>@empty<tr><td colspan="6">Tidak ada data untuk filter ini.</td></tr>@endforelse</tbody></table>
<h2>Occurrence</h2><p class="muted">Semua occurrence yang cocok dihitung dan ditampilkan terpisah dari evidence. Observation ID kosong berarti tidak ada evidence yang dapat dipetakan.</p><table><thead><tr><th>Occurrence</th><th>Jenis</th><th>Finding</th><th>Scan</th><th>Observation</th><th>Evidence snippet tersimpan</th></tr></thead><tbody>@forelse ($dataset['occurrences'] as $occurrence)<tr><td>{{ $occurrence->id }}</td><td>{{ ($isRepeatMap[(int) $occurrence->id] ?? false) ? 'Kemunculan ulang' : 'Temuan baru' }}</td><td>{{ $occurrence->finding_id }}</td><td>{{ $occurrence->scan_id }}</td><td>{{ $occurrence->observation_id ?? 'Tidak terhubung' }}</td><td>{{ $occurrence->evidence_snippet ?? 'Tidak tersedia' }}</td></tr>@empty<tr><td colspan="6">Tidak ada occurrence untuk filter ini.</td></tr>@endforelse</tbody></table>
<h2>Evidence terhubung</h2><p class="muted">Occurrence tanpa observation tidak dipasangkan dengan evidence. Total occurrence: {{ $dataset['metrics']['occurrences'] }}; evidence terhubung: {{ $dataset['metrics']['evidence'] }}.</p><table><thead><tr><th>Finding</th><th>Scan</th><th>Identity</th><th>Judul</th><th>Cuplikan</th><th>Status analisis</th><th>Alasan</th></tr></thead><tbody>@forelse ($dataset['evidence'] as $occurrence)<tr><td>{{ $occurrence->finding_id }}</td><td>{{ $occurrence->scan_id }}</td><td>{{ $occurrence->observation->identity }}</td><td>{{ $occurrence->observation->html_title ?? 'Tidak tersedia' }}</td><td>{{ $occurrence->observation->selected_text_snippet ?? 'Tidak tersedia' }}</td><td>{{ $occurrence->observation->analysis_status ?? 'Tidak tersedia' }}</td><td>{{ $occurrence->observation->analysis_reason ?? 'Tidak tersedia' }}</td></tr>@empty<tr><td colspan="7">Tidak ada evidence terhubung untuk filter ini.</td></tr>@endforelse</tbody></table>
@endif

@if ($filter->includesAvailability())
<h2>Rincian Pemeriksaan Ketersediaan Akses</h2>
<table><thead><tr><th>ID</th><th>Waktu (WIB)</th><th>URL Exact</th><th>Klasifikasi</th><th>HTTP / Percobaan</th><th>Catatan</th></tr></thead><tbody>
@forelse ($dataset['availability_checks'] as $chk)
<tr>
    <td>{{ $chk->id }}</td>
    <td>{{ ($chk->finished_at ?? $chk->created_at)?->copy()->timezone(\App\Reports\ReportFilter::TIMEZONE)->format('Y-m-d H:i') }} WIB</td>
    <td>{{ $chk->target_url }}</td>
    <td>{{ \App\Reports\ScanReportQuery::availabilityClassificationLabel($chk->classification) }}</td>
    <td>{{ $chk->http_status !== null ? 'HTTP '.$chk->http_status : ($chk->error_type ?: '-') }} ({{ $chk->attempt_count }}/{{ $chk->max_attempts }})</td>
    <td>{{ $chk->reason ?: $chk->in_app_notice ?: '-' }}</td>
</tr>
@empty
<tr><td colspan="6">Tidak ada pemeriksaan ketersediaan akses pada filter ini.</td></tr>
@endforelse
</tbody></table>
@endif

@if ($filter->includesCertificate())
<h2>Rincian Pemeriksaan Sertifikat SSL/TLS</h2>
<table><thead><tr><th>ID</th><th>Waktu (WIB)</th><th>Hostname</th><th>Klasifikasi</th><th>Sisa Hari</th><th>Host / Chain</th><th>Catatan</th></tr></thead><tbody>
@forelse ($dataset['certificate_checks'] as $cert)
<tr>
    <td>{{ $cert->id }}</td>
    <td>{{ ($cert->checked_at ?? $cert->finished_at ?? $cert->created_at)?->copy()->timezone(\App\Reports\ReportFilter::TIMEZONE)->format('Y-m-d H:i') }} WIB</td>
    <td>{{ $cert->host_snapshot }}:443</td>
    <td>{{ \App\Reports\ScanReportQuery::certificateClassificationLabel($cert->classification) }}</td>
    <td>{{ $cert->days_remaining !== null ? $cert->days_remaining.' hari' : '-' }}</td>
    <td>{{ $cert->hostname_matches === true ? 'Cocok' : ($cert->hostname_matches === false ? 'Mismatch' : 'Belum pasti') }} / {{ $cert->chain_valid === true ? 'Valid' : ($cert->chain_valid === false ? 'Tidak valid' : 'Belum pasti') }}</td>
    <td>{{ $cert->reason ?: ($cert->failure_code ?: '-') }}</td>
</tr>
@empty
<tr><td colspan="7">Tidak ada pemeriksaan sertifikat SSL/TLS pada filter ini.</td></tr>
@endforelse
</tbody></table>
@endif
</body></html>
