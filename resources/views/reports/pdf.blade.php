<!doctype html>
@php
    $isPublic = ($dataset['dataset_mode'] ?? 'fixture') === 'public';
    $healthSummary = $dataset['health_summary'] ?? [
        'availability' => ['total' => 0, 'by_classification' => []],
        'certificate' => ['total' => 0, 'by_classification' => []],
    ];
@endphp
<html lang="id"><head><meta charset="utf-8"><title>Laporan scan</title><style>body{font-family:DejaVu Sans,sans-serif;font-size:10px;color:#111}h1{font-size:18px}h2{font-size:13px;margin-top:18px}table{border-collapse:collapse;width:100%;margin-top:6px}th,td{border:1px solid #888;padding:4px;text-align:left;vertical-align:top}th{background:#eee}.meta{margin:2px 0}.muted{color:#555}.page-break{page-break-before:always}</style></head><body>
<h1>Laporan scan</h1>
<p class="meta">Mode dataset: {{ $isPublic ? 'Publik (cakupan resmi terdaftar)' : 'Fixture / simulasi lokal' }}</p>
<p class="meta">Periode: {{ $filter->fromLocal }} sampai {{ $filter->toLocal }} ({{ \App\Reports\ReportFilter::TIMEZONE }})</p>
<p class="meta">Dicetak: {{ $printedAt->toIso8601String() }} UTC</p>
<p class="meta">Target ID: {{ $filter->targetIds === [] ? 'Semua target' : implode(', ', $filter->targetIds) }}</p>
<p class="meta">Kategori: {{ $filter->category ?? 'Semua kategori' }}</p>
<p class="meta">Status review: {{ $filter->reviewStatus ?? 'Semua status' }}</p>
@if ($isPublic)
<p class="meta">Catatan: Ringkasan pemeriksaan publik berdasarkan data tersimpan pada halaman exact terdaftar. Status no_signal tidak berarti seluruh subdomain bebas injeksi pada path lain.</p>
@else
<p class="meta">Catatan: data fixture/simulasi lokal; bukan klaim pemeriksaan publik. Pemeriksaan crawler hanya melihat beranda saat diperiksa; status no_signal tidak berarti seluruh subdomain bersih.</p>
@endif
<p class="meta">Batas dataset: {{ config('reports.limits.findings') }} findings / {{ config('reports.limits.occurrences') }} occurrences. Batas renderer: {{ config('reports.pdf_render_limits.findings') }} findings / {{ config('reports.pdf_render_limits.occurrences') }} occurrences / {{ config('reports.pdf_render_limits.evidence') }} evidence. Dataset yang melewati batas ditolak, bukan dipotong.</p>
<h2>Ringkasan</h2><table><tbody>
<tr><th>Total scan</th><td>{{ $dataset['metrics']['scans'] }}</td></tr><tr><th>Scan dengan finding cocok</th><td>{{ $dataset['metrics']['matching_scans'] }}</td></tr><tr><th>Temuan baru</th><td>{{ $dataset['metrics']['new_findings'] }}</td></tr><tr><th>Occurrence</th><td>{{ $dataset['metrics']['occurrences'] }}</td></tr><tr><th>Evidence terhubung</th><td>{{ $dataset['metrics']['evidence'] }}</td></tr>
</tbody></table>
<h2>Ringkasan kesehatan layanan (terpisah dari judol)</h2>
<table><thead><tr><th>Modul</th><th>Total cek selesai/gagal</th><th>Rincian klasifikasi</th></tr></thead><tbody>
<tr>
    <td>Ketersediaan akses</td>
    <td>{{ $healthSummary['availability']['total'] }}</td>
    <td>@if ($healthSummary['availability']['by_classification'] !== []){{ collect($healthSummary['availability']['by_classification'])->map(fn (array $row): string => $row['label'].': '.$row['count'])->implode(' · ') }}@else Tidak ada pemeriksaan ketersediaan akses pada periode ini. @endif</td>
</tr>
<tr>
    <td>Sertifikat SSL/TLS</td>
    <td>{{ $healthSummary['certificate']['total'] }}</td>
    <td>@if ($healthSummary['certificate']['by_classification'] !== []){{ collect($healthSummary['certificate']['by_classification'])->map(fn (array $row): string => $row['label'].': '.$row['count'])->implode(' · ') }}@else Tidak ada pemeriksaan sertifikat SSL/TLS pada periode ini. @endif</td>
</tr>
</tbody></table>
<h2>Lifecycle scan</h2><table><thead><tr><th>Status</th><th>Trigger</th><th>Jumlah</th></tr></thead><tbody>@forelse ($dataset['scan_lifecycle'] as $row)<tr><td>{{ $row['status'] }}</td><td>{{ $row['trigger'] }}</td><td>{{ $row['count'] }}</td></tr>@empty<tr><td colspan="3">Tidak ada scan pada filter ini.</td></tr>@endforelse</tbody></table>
<h2>Ringkasan audit review</h2><table><thead><tr><th>Status review saat ini</th><th>Temuan baru</th></tr></thead><tbody>@forelse ($dataset['review_statuses'] as $row)<tr><td>{{ $row['status'] }}</td><td>{{ $row['count'] }}</td></tr>@empty<tr><td colspan="2">Tidak ada temuan baru pada filter ini.</td></tr>@endforelse</tbody></table>
<h2>Temuan baru</h2><table><thead><tr><th>ID</th><th>Target</th><th>Kategori</th><th>Severity</th><th>Review</th><th>First seen UTC</th></tr></thead><tbody>@forelse ($dataset['findings'] as $finding)<tr><td>{{ $finding->id }}</td><td>{{ $finding->target?->host ?? 'Tidak tersedia' }}</td><td>{{ $finding->category }}</td><td>{{ $finding->severity }}</td><td>{{ $finding->review_status }}</td><td>{{ $finding->first_seen_at?->utc()->toIso8601String() }}</td></tr>@empty<tr><td colspan="6">Tidak ada data untuk filter ini.</td></tr>@endforelse</tbody></table>
<h2>Occurrence</h2><p class="muted">Semua occurrence yang cocok dihitung dan ditampilkan terpisah dari evidence. Observation ID kosong berarti tidak ada evidence yang dapat dipetakan.</p><table><thead><tr><th>Occurrence</th><th>Finding</th><th>Scan</th><th>Observation</th><th>Evidence snippet tersimpan</th></tr></thead><tbody>@forelse ($dataset['occurrences'] as $occurrence)<tr><td>{{ $occurrence->id }}</td><td>{{ $occurrence->finding_id }}</td><td>{{ $occurrence->scan_id }}</td><td>{{ $occurrence->observation_id ?? 'Tidak terhubung' }}</td><td>{{ $occurrence->evidence_snippet ?? 'Tidak tersedia' }}</td></tr>@empty<tr><td colspan="5">Tidak ada occurrence untuk filter ini.</td></tr>@endforelse</tbody></table>
<h2>Evidence terhubung</h2><p class="muted">Occurrence tanpa observation tidak dipasangkan dengan evidence. Total occurrence: {{ $dataset['metrics']['occurrences'] }}; evidence terhubung: {{ $dataset['metrics']['evidence'] }}.</p><table><thead><tr><th>Finding</th><th>Scan</th><th>Identity</th><th>Judul</th><th>Cuplikan</th><th>Status analisis</th><th>Alasan</th></tr></thead><tbody>@forelse ($dataset['evidence'] as $occurrence)<tr><td>{{ $occurrence->finding_id }}</td><td>{{ $occurrence->scan_id }}</td><td>{{ $occurrence->observation->identity }}</td><td>{{ $occurrence->observation->html_title ?? 'Tidak tersedia' }}</td><td>{{ $occurrence->observation->selected_text_snippet ?? 'Tidak tersedia' }}</td><td>{{ $occurrence->observation->analysis_status ?? 'Tidak tersedia' }}</td><td>{{ $occurrence->observation->analysis_reason ?? 'Tidak tersedia' }}</td></tr>@empty<tr><td colspan="7">Tidak ada evidence terhubung untuk filter ini.</td></tr>@endforelse</tbody></table>
</body></html>
