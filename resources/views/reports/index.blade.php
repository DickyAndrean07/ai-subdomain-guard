<x-layouts::app title="Laporan scan">
    @php
        $isPublic = ($dataset['dataset_mode'] ?? 'fixture') === 'public';
        $healthSummary = $dataset['health_summary'] ?? [
            'availability' => ['total' => 0, 'by_classification' => []],
            'certificate' => ['total' => 0, 'by_classification' => []],
        ];
    @endphp

    <div class="td-page p-4">
        <div class="section-banner">
            <div>
                <p class="kicker">Laporan &amp; Ekspor PDF · {{ $isPublic ? 'Dataset publik' : 'Simulasi fixture' }}</p>
                <h1>Laporan scan</h1>
                @if ($isPublic)
                    <p class="mt-1 text-sm">Ringkasan pemeriksaan publik berdasarkan data tersimpan pada cakupan resmi (bukan klaim bebas injeksi di luar halaman exact yang diperiksa).</p>
                @else
                    <p class="mt-1 text-sm">Ringkasan fixture berdasarkan data tersimpan. Ini bukan klaim pemeriksaan publik.</p>
                @endif
            </div>
            <a class="action" href="{{ route('reports.pdf', request()->query()) }}">Unduh PDF</a>
        </div>

        @if ($errors->has('report'))
            <div role="alert" class="rounded border border-red-500/50 bg-red-500/10 p-3 text-sm text-red-800 dark:text-red-200">{{ $errors->first('report') }}</div>
        @endif

        <form method="GET" action="{{ route('reports.index') }}" data-auto-submit="true" aria-label="Filter laporan scan" class="td-panel">
            <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-5">
                <label class="text-sm font-medium">
                    Mulai WIB
                    <input name="from" type="date" value="{{ $filter->fromLocal }}" required class="mt-1 block w-full rounded border border-zinc-400 p-2 text-sm">
                </label>
                <label class="text-sm font-medium">
                    Sampai WIB
                    <input name="to" type="date" value="{{ $filter->toLocal }}" required class="mt-1 block w-full rounded border border-zinc-400 p-2 text-sm">
                </label>
                <label class="text-sm font-medium">
                    Target
                    <select name="target_id" class="mt-1 block w-full rounded border border-zinc-400 p-2 text-sm">
                        <option value="">Semua target</option>
                        @foreach ($targets as $targetOption)
                            <option value="{{ $targetOption->id }}" @selected(($filter->targetIds[0] ?? null) === $targetOption->id)>{{ $targetOption->host }}</option>
                        @endforeach
                    </select>
                </label>
                <label class="text-sm font-medium">
                    Kategori temuan
                    <input name="category" value="{{ $filter->category ?? '' }}" placeholder="Semua kategori" class="mt-1 block w-full rounded border border-zinc-400 p-2 text-sm">
                </label>
                <label class="text-sm font-medium">
                    Status review
                    <select name="review_status" class="mt-1 block w-full rounded border border-zinc-400 p-2 text-sm">
                        <option value="">Semua</option>
                        @foreach (['needs_review', 'confirmed', 'dismissed', 'resolved'] as $status)
                            <option value="{{ $status }}" @selected($filter->reviewStatus === $status)>{{ $status }}</option>
                        @endforeach
                    </select>
                </label>
            </div>
            <p class="mt-3 mb-0 text-xs text-zinc-600 dark:text-zinc-300">
                Filter aktif: target {{ $filter->targetIds === [] ? 'semua' : implode(', ', $filter->targetIds) }}, kategori {{ $filter->category ?? 'semua' }}, status {{ $filter->reviewStatus ?? 'semua' }}, periode {{ $filter->fromLocal }}–{{ $filter->toLocal }} WIB. Batas layar: 50 findings/halaman dan 100 occurrences/halaman.
            </p>
        </form>

        <section aria-labelledby="metrics-heading" class="grid gap-3 sm:grid-cols-2 lg:grid-cols-5">
            <h2 id="metrics-heading" class="sr-only">Metrik laporan</h2>
            @foreach ([['Total scan', 'scans', true], ['Scan dengan finding cocok', 'matching_scans', false], ['Temuan baru', 'new_findings', false], ['Occurrence', 'occurrences', false], ['Evidence terhubung', 'evidence', false]] as [$label, $key, $isDark])
                <dl class="sch-kpi m-0 {{ $isDark ? 'is-dark' : '' }}">
                    <dt class="sch-kpi-label">{{ $label }}</dt>
                    <dd class="text-2xl font-semibold">{{ $dataset['metrics'][$key] }}</dd>
                </dl>
            @endforeach
        </section>

        {{-- Separate B03 & B04 Health Summary --}}
        <section class="td-panel" aria-labelledby="report-health-heading">
            <div class="td-panel-head">
                <div>
                    <h2 id="report-health-heading">Ringkasan Kesehatan Layanan (Terpisah dari Temuan Judol)</h2>
                    <p>Agregasi pemeriksaan ketersediaan akses dan sertifikat SSL/TLS pada periode &amp; target yang sama.</p>
                </div>
            </div>
            <div class="grid gap-4 md:grid-cols-2">
                <div class="td-tls-cell">
                    <div class="flex items-center justify-between gap-2">
                        <strong class="text-sm">Ketersediaan Akses</strong>
                        <span class="td-pill is-none">{{ $healthSummary['availability']['total'] }} cek</span>
                    </div>
                    @if ($healthSummary['availability']['by_classification'] !== [])
                        <ul class="mt-2.5 flex flex-wrap gap-2 p-0 list-none">
                            @foreach ($healthSummary['availability']['by_classification'] as $row)
                                @php
                                    $pillCls = match ($row['classification']) {
                                        'responding' => 'is-ok',
                                        'responding_with_error' => 'is-warn',
                                        'unreachable_from_probe' => 'is-danger',
                                        default => 'is-none',
                                    };
                                @endphp
                                <li class="td-pill {{ $pillCls }}">{{ $row['label'] }}: {{ $row['count'] }}</li>
                            @endforeach
                        </ul>
                    @else
                        <p class="mt-2 mb-0 text-xs text-zinc-500 dark:text-zinc-400">Belum ada pemeriksaan ketersediaan akses selesai pada periode ini.</p>
                    @endif
                </div>

                <div class="td-tls-cell">
                    <div class="flex items-center justify-between gap-2">
                        <strong class="text-sm">Sertifikat SSL/TLS</strong>
                        <span class="td-pill is-none">{{ $healthSummary['certificate']['total'] }} cek</span>
                    </div>
                    @if ($healthSummary['certificate']['by_classification'] !== [])
                        <ul class="mt-2.5 flex flex-wrap gap-2 p-0 list-none">
                            @foreach ($healthSummary['certificate']['by_classification'] as $row)
                                @php
                                    $pillCls = match ($row['classification']) {
                                        'valid' => 'is-ok',
                                        'expiring_soon' => 'is-warn',
                                        'invalid' => 'is-danger',
                                        default => 'is-none',
                                    };
                                @endphp
                                <li class="td-pill {{ $pillCls }}">{{ $row['label'] }}: {{ $row['count'] }}</li>
                            @endforeach
                        </ul>
                    @else
                        <p class="mt-2 mb-0 text-xs text-zinc-500 dark:text-zinc-400">Belum ada pemeriksaan sertifikat SSL/TLS selesai pada periode ini.</p>
                    @endif
                </div>
            </div>
        </section>

        @if ($dataset['metrics']['new_findings'] === 0 && $dataset['metrics']['occurrences'] === 0)
            <div class="sch-empty">Tidak ada data untuk filter ini.</div>
        @else
            <section class="td-panel">
                <div class="td-panel-head">
                    <div>
                        <h2>Temuan baru</h2>
                        <p>Menampilkan halaman {{ $findingsPage->currentPage() }} dari {{ $findingsPage->lastPage() }}; total cocok {{ $findingsPage->total() }}.</p>
                    </div>
                </div>
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-sm">
                        <thead>
                            <tr class="border-b border-zinc-300/70 text-xs uppercase text-zinc-500 dark:border-zinc-700 dark:text-zinc-400">
                                <th>ID</th><th>Target</th><th>Kategori</th><th>Severity</th><th>Review</th><th>First seen UTC</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($findingsPage as $finding)
                                <tr class="border-t border-zinc-200 dark:border-zinc-800">
                                    <td class="font-mono">{{ $finding->id }}</td>
                                    <td class="font-mono">{{ $finding->target?->host ?? 'Tidak tersedia' }}</td>
                                    <td>{{ $finding->category }}</td>
                                    <td>{{ $finding->severity }}</td>
                                    <td>{{ $finding->review_status }}</td>
                                    <td class="font-mono text-xs">{{ $finding->first_seen_at?->utc()->toIso8601String() }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                <div class="mt-3">{{ $findingsPage->withQueryString()->links() }}</div>
            </section>

            <section class="td-panel">
                <div class="td-panel-head">
                    <div>
                        <h2>Occurrence dan evidence</h2>
                        <p>Menampilkan halaman {{ $occurrencesPage->currentPage() }} dari {{ $occurrencesPage->lastPage() }}; total cocok {{ $occurrencesPage->total() }}.</p>
                    </div>
                </div>
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-sm">
                        <thead>
                            <tr class="border-b border-zinc-300/70 text-xs uppercase text-zinc-500 dark:border-zinc-700 dark:text-zinc-400">
                                <th>Finding</th><th>Scan</th><th>Observation</th><th>Evidence</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($occurrencesPage as $occurrence)
                                <tr class="border-t border-zinc-200 align-top dark:border-zinc-800">
                                    <td class="font-mono">{{ $occurrence->finding_id }}</td>
                                    <td class="font-mono">{{ $occurrence->scan_id }}</td>
                                    <td>{{ $occurrence->observation?->identity ?? 'Tidak terhubung' }}</td>
                                    <td>{{ $occurrence->observation?->selected_text_snippet ?? 'Tidak tersedia' }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                <div class="mt-3">{{ $occurrencesPage->withQueryString()->links() }}</div>
            </section>
        @endif
    </div>
</x-layouts::app>
