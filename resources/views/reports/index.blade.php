<x-layouts::app title="Laporan scan">
    @php
        $isPublic = ($dataset['dataset_mode'] ?? 'fixture') === 'public';
        $healthSummary = $dataset['health_summary'] ?? [
            'availability' => ['total' => 0, 'by_classification' => []],
            'certificate' => ['total' => 0, 'by_classification' => []],
        ];
        $dailyRecap = $dataset['daily_recap'] ?? [];
        $exportParams = $filter->toQueryParams(['day' => null]);
        $todayWib = now(\App\Reports\ReportFilter::TIMEZONE)->format('Y-m-d');

        $selectedTargetHost = null;
        if (count($filter->targetIds) === 1) {
            $selectedTargetHost = $targets->firstWhere('id', $filter->targetIds[0])?->host;
        }

        $availPillClass = static fn (?string $cls): string => match ($cls) {
            'responding' => 'is-ok',
            'responding_with_error' => 'is-warn',
            'unreachable_from_probe' => 'is-danger',
            default => 'is-none',
        };
        $certPillClass = static fn (?string $cls): string => match ($cls) {
            'valid' => 'is-ok',
            'expiring_soon' => 'is-warn',
            'invalid' => 'is-danger',
            default => 'is-none',
        };

        $hasAnyRecordsForActiveType = ($filter->includesJudol() && ($dataset['metrics']['new_findings'] > 0 || $dataset['metrics']['occurrences'] > 0))
            || ($filter->includesAvailability() && $healthSummary['availability']['total'] > 0)
            || ($filter->includesCertificate() && $healthSummary['certificate']['total'] > 0);
    @endphp

    <div class="td-page p-4">
        <div class="section-banner">
            <div class="min-w-0 flex-1">
                <p class="kicker">Pusat Laporan &amp; Ekspor · {{ $isPublic ? 'Dataset publik' : 'Simulasi fixture' }}</p>
                <h1>Laporan scan</h1>
                @if ($isPublic)
                    <p class="mt-1 text-sm">Ringkasan pemeriksaan publik berdasarkan data tersimpan pada cakupan resmi (bukan klaim bebas injeksi di luar halaman exact yang diperiksa).</p>
                @else
                    <p class="mt-1 text-sm">Ringkasan fixture berdasarkan data tersimpan. Ini bukan klaim pemeriksaan publik.</p>
                @endif
            </div>
            <div class="td-banner-actions">
                <a class="action" style="margin-top:0" href="{{ route('reports.pdf', $exportParams) }}">Unduh PDF</a>
                <a class="td-btn-dark is-emerald" href="{{ route('reports.xlsx', $exportParams) }}">Unduh Excel (.xlsx)</a>
            </div>
        </div>

        @if ($errors->has('report'))
            <div role="alert" class="rounded border border-red-500/50 bg-red-500/10 p-3 text-sm text-red-800 dark:text-red-200">{{ $errors->first('report') }}</div>
        @endif
        @error('to')
            <div role="alert" class="rounded border border-red-500/50 bg-red-500/10 p-3 text-sm text-red-800 dark:text-red-200">{{ $message }}</div>
        @enderror

        {{-- Filter & Preset Control Panel --}}
        <section class="td-panel space-y-4" aria-label="Pengaturan periode dan jenis laporan">
            <div class="rep-toolbar">
                <div class="rep-group">
                    <span class="rep-group-label">Periode (WIB)</span>
                    <div class="rep-pills" role="group" aria-label="Pilih preset periode laporan">
                        @foreach ([
                            \App\Reports\ReportFilter::PERIOD_DAILY => 'Harian',
                            \App\Reports\ReportFilter::PERIOD_WEEKLY => 'Mingguan (Sen–Min)',
                            \App\Reports\ReportFilter::PERIOD_MONTHLY => 'Bulanan',
                            \App\Reports\ReportFilter::PERIOD_CUSTOM => 'Manual',
                        ] as $periodKey => $periodLabel)
                            <a @class(['rep-pill', 'is-active' => $filter->period === $periodKey])
                               href="{{ route('reports.index', $filter->toQueryParams([
                                   'period' => $periodKey,
                                   'anchor' => $periodKey === \App\Reports\ReportFilter::PERIOD_CUSTOM ? null : ($filter->anchorLocal !== '' ? $filter->anchorLocal : $todayWib),
                                   'from' => $periodKey === \App\Reports\ReportFilter::PERIOD_CUSTOM ? $filter->fromLocal : null,
                                   'to' => $periodKey === \App\Reports\ReportFilter::PERIOD_CUSTOM ? $filter->toLocal : null,
                                   'day' => null,
                               ])) }}"
                               @if ($filter->period === $periodKey) aria-current="true" @endif>
                                {{ $periodLabel }}
                            </a>
                        @endforeach
                    </div>
                </div>

                <div class="rep-nav-period">
                    @if ($filter->period !== \App\Reports\ReportFilter::PERIOD_CUSTOM)
                        <a class="rep-step-btn" href="{{ route('reports.index', $filter->toQueryParams(['anchor' => $filter->shiftedAnchor(-1), 'day' => null])) }}">← Sebelumnya</a>
                        <a class="rep-step-btn" href="{{ route('reports.index', $filter->toQueryParams(['anchor' => $todayWib, 'day' => null])) }}">Hari ini</a>
                        <a class="rep-step-btn" href="{{ route('reports.index', $filter->toQueryParams(['anchor' => $filter->shiftedAnchor(1), 'day' => null])) }}">Berikutnya →</a>
                    @endif
                </div>
            </div>

            <div class="rep-group">
                <span class="rep-group-label">Jenis Laporan</span>
                <div class="rep-pills" role="group" aria-label="Filter jenis laporan">
                    @foreach ([
                        \App\Reports\ReportFilter::TYPE_ALL => 'Semua jenis (terpisah)',
                        \App\Reports\ReportFilter::TYPE_JUDOL => 'Indikasi judol/SEO spam',
                        \App\Reports\ReportFilter::TYPE_AVAILABILITY => 'Ketersediaan akses',
                        \App\Reports\ReportFilter::TYPE_CERTIFICATE => 'Sertifikat SSL/TLS',
                    ] as $typeKey => $typeLabel)
                        <a @class(['rep-pill', 'is-active' => $filter->reportType === $typeKey])
                           href="{{ route('reports.index', $filter->toQueryParams(['type' => $typeKey, 'day' => $filter->selectedDay])) }}"
                           @if ($filter->reportType === $typeKey) aria-current="true" @endif>
                            {{ $typeLabel }}
                        </a>
                    @endforeach
                </div>
            </div>

            <form method="GET" action="{{ route('reports.index') }}" data-auto-submit="true" data-report-filter-form aria-label="Filter laporan scan" class="border-t border-zinc-200/80 pt-3 dark:border-zinc-800">
                <input type="hidden" name="period" value="{{ $filter->period }}" data-report-period-input>
                @if ($filter->period !== \App\Reports\ReportFilter::PERIOD_CUSTOM)
                    <input type="hidden" name="anchor" value="{{ $filter->anchorLocal }}" data-report-anchor-input>
                @endif
                <input type="hidden" name="type" value="{{ $filter->reportType }}">

                <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-5">
                    <label class="text-sm font-medium">
                        Mulai WIB
                        <input name="from" type="date" value="{{ $filter->fromLocal }}" required data-report-manual-date class="mt-1 block w-full rounded border border-zinc-400 p-2 text-sm">
                    </label>
                    <label class="text-sm font-medium">
                        Sampai WIB
                        <input name="to" type="date" value="{{ $filter->toLocal }}" required data-report-manual-date class="mt-1 block w-full rounded border border-zinc-400 p-2 text-sm">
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
                        Kategori temuan (Judol)
                        <input name="category" value="{{ $filter->category ?? '' }}" placeholder="Semua kategori" @disabled(! $filter->includesJudol()) class="mt-1 block w-full rounded border border-zinc-400 p-2 text-sm disabled:opacity-50">
                    </label>
                    <label class="text-sm font-medium">
                        Status review (Judol)
                        <select name="review_status" @disabled(! $filter->includesJudol()) class="mt-1 block w-full rounded border border-zinc-400 p-2 text-sm disabled:opacity-50">
                            <option value="">Semua</option>
                            @foreach (['needs_review', 'confirmed', 'dismissed', 'resolved'] as $status)
                                <option value="{{ $status }}" @selected($filter->reviewStatus === $status)>{{ $status }}</option>
                            @endforeach
                        </select>
                    </label>
                </div>

                <p class="mt-3 mb-0 text-xs text-zinc-600 dark:text-zinc-300">
                    Filter aktif: periode <strong>{{ $filter->periodLabel() }}</strong> ({{ $filter->fromLocal }}–{{ $filter->toLocal }} WIB), jenis <strong>{{ $filter->reportTypeLabel() }}</strong>, target {{ $selectedTargetHost ?? ($filter->targetIds === [] ? 'semua' : implode(', ', $filter->targetIds)) }}@if ($filter->includesJudol()), kategori {{ $filter->category ?? 'semua' }}, status {{ $filter->reviewStatus ?? 'semua' }}@endif. Batas layar: 50 baris/halaman.
                </p>
            </form>
        </section>

        {{-- Non-verdict separation notice --}}
        <p role="note" class="m-0 rounded border border-zinc-300/80 bg-zinc-500/5 px-4 py-2.5 text-xs text-zinc-700 dark:border-zinc-700 dark:text-zinc-300">
            <strong>Pemisahan istilah:</strong> Pemeriksaan <em>Ketersediaan Akses</em> dan <em>Sertifikat SSL/TLS</em> adalah hasil pemeriksaan teknis terpisah, <strong>bukan</strong> temuan judol, <strong>bukan</strong> vonis situs down, dan <strong>bukan</strong> insiden terkonfirmasi. Temuan baru dihitung per kasus unik (pertama terlihat); kemunculan ulang dicatat terpisah.
        </p>

        {{-- Metrics KPIs --}}
        @if ($filter->includesJudol())
            <section aria-labelledby="metrics-heading" class="grid gap-3 sm:grid-cols-2 lg:grid-cols-6">
                <h2 id="metrics-heading" class="sr-only">Metrik indikasi judol dan scan</h2>
                @foreach ([
                    ['Total scan', 'scans', true],
                    ['Scan dengan finding cocok', 'matching_scans', false],
                    ['Temuan baru', 'new_findings', false],
                    ['Kemunculan ulang', 'repeat_occurrences', false],
                    ['Occurrence', 'occurrences', false],
                    ['Evidence terhubung', 'evidence', false],
                ] as [$label, $key, $isDark])
                    <dl class="sch-kpi m-0 {{ $isDark ? 'is-dark' : '' }}">
                        <dt class="sch-kpi-label">{{ $label }}</dt>
                        <dd class="text-2xl font-semibold">{{ $dataset['metrics'][$key] }}</dd>
                    </dl>
                @endforeach
            </section>
        @endif

        {{-- Separate Availability & Certificate Health Summary --}}
        @if ($filter->includesAvailability() || $filter->includesCertificate())
            <section class="td-panel" aria-labelledby="report-health-heading">
                <div class="td-panel-head">
                    <div>
                        <h2 id="report-health-heading">Ringkasan Hasil Pemeriksaan Teknis (Terpisah dari Temuan Judol)</h2>
                        <p>Agregasi pemeriksaan ketersediaan akses dan sertifikat SSL/TLS pada periode &amp; target yang sama.</p>
                    </div>
                </div>
                <div class="grid gap-4 {{ ($filter->includesAvailability() && $filter->includesCertificate()) ? 'md:grid-cols-2' : '' }}">
                    @if ($filter->includesAvailability())
                        <div class="td-tls-cell">
                            <div class="flex items-center justify-between gap-2">
                                <strong class="text-sm">Ketersediaan Akses</strong>
                                <span class="td-pill is-none">{{ $healthSummary['availability']['total'] }} cek</span>
                            </div>
                            @if ($healthSummary['availability']['by_classification'] !== [])
                                <ul class="mt-2.5 flex flex-wrap gap-2 p-0 list-none">
                                    @foreach ($healthSummary['availability']['by_classification'] as $row)
                                        <li class="td-pill {{ $availPillClass($row['classification']) }}">{{ $row['label'] }}: {{ $row['count'] }}</li>
                                    @endforeach
                                </ul>
                            @else
                                <p class="mt-2 mb-0 text-xs text-zinc-500 dark:text-zinc-400">Belum ada pemeriksaan ketersediaan akses selesai/gagal pada periode ini.</p>
                            @endif
                        </div>
                    @endif

                    @if ($filter->includesCertificate())
                        <div class="td-tls-cell">
                            <div class="flex items-center justify-between gap-2">
                                <strong class="text-sm">Sertifikat SSL/TLS</strong>
                                <span class="td-pill is-none">{{ $healthSummary['certificate']['total'] }} cek</span>
                            </div>
                            @if ($healthSummary['certificate']['by_classification'] !== [])
                                <ul class="mt-2.5 flex flex-wrap gap-2 p-0 list-none">
                                    @foreach ($healthSummary['certificate']['by_classification'] as $row)
                                        <li class="td-pill {{ $certPillClass($row['classification']) }}">{{ $row['label'] }}: {{ $row['count'] }}</li>
                                    @endforeach
                                </ul>
                            @else
                                <p class="mt-2 mb-0 text-xs text-zinc-500 dark:text-zinc-400">Belum ada pemeriksaan sertifikat SSL/TLS selesai/gagal pada periode ini.</p>
                            @endif
                        </div>
                    @endif
                </div>
            </section>
        @endif

        {{-- Clickable Daily Recap --}}
        <section class="td-panel" aria-labelledby="daily-recap-heading">
            <div class="td-panel-head">
                <div>
                    <h2 id="daily-recap-heading">Rekap Harian (WIB)</h2>
                    <p>Klik tanggal untuk membuka rincian dan bukti pada hari, target, serta jenis laporan yang sama.</p>
                </div>
                <span class="td-pill is-none">{{ count($dailyRecap) }} hari beraktivitas</span>
            </div>

            @if ($dailyRecap === [])
                <div class="sch-empty" role="status">Belum ada aktivitas pemeriksaan atau temuan pada rentang tanggal ini.</div>
            @else
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-sm">
                        <thead>
                            <tr class="border-b border-zinc-300/70 text-xs uppercase text-zinc-500 dark:border-zinc-700 dark:text-zinc-400">
                                <th>Tanggal (WIB)</th>
                                @if ($filter->includesJudol())
                                    <th>Scan</th>
                                    <th>Temuan baru</th>
                                    <th>Kemunculan ulang</th>
                                    <th>Evidence</th>
                                @endif
                                @if ($filter->includesAvailability())
                                    <th>Ketersediaan Akses</th>
                                @endif
                                @if ($filter->includesCertificate())
                                    <th>Sertifikat SSL/TLS</th>
                                @endif
                                <th>Rincian</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($dailyRecap as $day)
                                @php
                                    $isSelectedDay = $filter->selectedDay === $day['date'];
                                    $drillUrl = route('reports.index', $filter->toQueryParams(['day' => $day['date']])).'#rincian-harian';
                                @endphp
                                <tr @class(['border-t border-zinc-200 dark:border-zinc-800 rep-recap-row', 'is-selected' => $isSelectedDay])>
                                    <td class="whitespace-nowrap font-mono text-xs font-semibold">
                                        <a href="{{ $drillUrl }}" class="underline">{{ $day['date'] }}</a>
                                        <span class="block font-sans text-[11px] font-normal text-zinc-500 dark:text-zinc-400">{{ $day['date_label'] }}</span>
                                    </td>
                                    @if ($filter->includesJudol())
                                        <td class="font-mono">{{ $day['scans'] }}</td>
                                        <td>
                                            <span class="td-pill {{ $day['new_findings'] > 0 ? 'is-danger' : 'is-none' }}">{{ $day['new_findings'] }}</span>
                                        </td>
                                        <td>
                                            <span class="td-pill {{ $day['repeat_occurrences'] > 0 ? 'is-warn' : 'is-none' }}">{{ $day['repeat_occurrences'] }}</span>
                                        </td>
                                        <td class="font-mono">{{ $day['evidence'] }}</td>
                                    @endif
                                    @if ($filter->includesAvailability())
                                        <td>
                                            @if ($day['availability_total'] === 0)
                                                <span class="text-xs text-zinc-500">0 cek</span>
                                            @else
                                                <div class="flex flex-wrap items-center gap-1">
                                                    <span class="td-pill is-none">{{ $day['availability_total'] }} cek</span>
                                                    @if ($day['availability_by_classification']['unreachable_from_probe'] > 0)
                                                        <span class="td-pill is-danger">Tidak terjangkau: {{ $day['availability_by_classification']['unreachable_from_probe'] }}</span>
                                                    @endif
                                                    @if ($day['availability_by_classification']['responding_with_error'] > 0)
                                                        <span class="td-pill is-warn">Error/dibatasi: {{ $day['availability_by_classification']['responding_with_error'] }}</span>
                                                    @endif
                                                    @if ($day['availability_by_classification']['inconclusive'] > 0)
                                                        <span class="td-pill is-none">Belum pasti: {{ $day['availability_by_classification']['inconclusive'] }}</span>
                                                    @endif
                                                    @if ($day['availability_by_classification']['responding'] > 0)
                                                        <span class="td-pill is-ok">Merespons: {{ $day['availability_by_classification']['responding'] }}</span>
                                                    @endif
                                                </div>
                                            @endif
                                        </td>
                                    @endif
                                    @if ($filter->includesCertificate())
                                        <td>
                                            @if ($day['certificate_total'] === 0)
                                                <span class="text-xs text-zinc-500">0 cek</span>
                                            @else
                                                <div class="flex flex-wrap items-center gap-1">
                                                    <span class="td-pill is-none">{{ $day['certificate_total'] }} cek</span>
                                                    @if ($day['certificate_by_classification']['invalid'] > 0)
                                                        <span class="td-pill is-danger">Tidak valid: {{ $day['certificate_by_classification']['invalid'] }}</span>
                                                    @endif
                                                    @if ($day['certificate_by_classification']['expiring_soon'] > 0)
                                                        <span class="td-pill is-warn">Segera habis: {{ $day['certificate_by_classification']['expiring_soon'] }}</span>
                                                    @endif
                                                    @if ($day['certificate_by_classification']['inconclusive'] > 0)
                                                        <span class="td-pill is-none">Belum pasti: {{ $day['certificate_by_classification']['inconclusive'] }}</span>
                                                    @endif
                                                    @if ($day['certificate_by_classification']['valid'] > 0)
                                                        <span class="td-pill is-ok">Valid: {{ $day['certificate_by_classification']['valid'] }}</span>
                                                    @endif
                                                </div>
                                            @endif
                                        </td>
                                    @endif
                                    <td class="whitespace-nowrap">
                                        <a href="{{ $drillUrl }}" class="text-xs font-semibold underline">
                                            {{ $isSelectedDay ? 'Sedang dibuka' : 'Buka rincian & bukti →' }}
                                        </a>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </section>

        {{-- Inline Daily Drilldown Detail Panel --}}
        @if ($dayDetail !== null)
            @php
                $dayFocusExportParams = $filter->toQueryParams([
                    'period' => \App\Reports\ReportFilter::PERIOD_DAILY,
                    'anchor' => $dayDetail['day_local'],
                    'from' => null,
                    'to' => null,
                    'day' => null,
                ]);
            @endphp
            <section id="rincian-harian" class="td-panel rep-drilldown space-y-4" aria-labelledby="day-detail-heading">
                <div class="td-panel-head">
                    <div>
                        <p class="m-0 font-mono text-xs uppercase text-zinc-500 dark:text-zinc-400">Rincian Harian Terpilih</p>
                        <h2 id="day-detail-heading">Detail &amp; Bukti Tanggal {{ $dayDetail['day_local'] }} ({{ $dayDetail['day_label'] }} WIB)</h2>
                        <p>Jenis: {{ $filter->reportTypeLabel() }} · Target: {{ $selectedTargetHost ?? 'Semua target' }}</p>
                    </div>
                    <div class="flex flex-wrap items-center gap-2">
                        <a class="rounded border border-zinc-400 px-3 py-1.5 text-xs font-semibold" href="{{ route('reports.pdf', $dayFocusExportParams) }}">PDF hari ini</a>
                        <a class="rounded border border-emerald-600/60 px-3 py-1.5 text-xs font-semibold" href="{{ route('reports.xlsx', $dayFocusExportParams) }}">Excel hari ini</a>
                        <a class="rounded border border-zinc-400 px-3 py-1.5 text-xs underline" href="{{ route('reports.index', $filter->toQueryParams(['day' => null])) }}">Tutup rincian</a>
                    </div>
                </div>

                @if ($filter->includesJudol())
                    <div class="space-y-2">
                        <h3 class="m-0 text-sm font-bold">Indikasi Judol / SEO Spam — Kemunculan &amp; Bukti ({{ $dayDetail['occurrences']->count() }})</h3>
                        @if ($dayDetail['occurrences']->isEmpty() && $dayDetail['findings']->isEmpty())
                            <p class="m-0 text-xs text-zinc-500 dark:text-zinc-400">Tidak ada temuan baru maupun kemunculan ulang indikasi judol pada tanggal ini.</p>
                        @else
                            <div class="overflow-x-auto">
                                <table class="w-full text-left text-xs">
                                    <thead>
                                        <tr class="border-b border-zinc-300/70 uppercase text-zinc-500 dark:border-zinc-700 dark:text-zinc-400">
                                            <th>Jenis</th><th>Target</th><th>Kategori &amp; Review</th><th>Identitas</th><th>Cuplikan Bukti Tersanitasi</th><th>Tautan</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        @foreach ($dayDetail['occurrences'] as $occ)
                                            @php $isRep = $dayDetail['occurrence_is_repeat'][(int) $occ->id] ?? false; @endphp
                                            <tr class="border-t border-zinc-200 align-top dark:border-zinc-800">
                                                <td class="whitespace-nowrap">
                                                    <span class="td-pill {{ $isRep ? 'is-warn' : 'is-danger' }}">
                                                        {{ $isRep ? 'Kemunculan ulang' : 'Temuan baru' }}
                                                    </span>
                                                </td>
                                                <td class="font-mono">{{ $occ->finding?->target?->host ?? '-' }}</td>
                                                <td>
                                                    <strong>{{ $occ->finding?->category ?? '-' }}</strong>
                                                    <span class="block text-zinc-500">{{ $occ->finding?->review_status ?? '-' }}</span>
                                                </td>
                                                <td class="font-mono">{{ $occ->observation?->identity ?? 'Tidak terhubung' }}</td>
                                                <td class="max-w-md break-words">{{ $occ->observation?->selected_text_snippet ?? $occ->evidence_snippet ?? 'Tidak tersedia' }}</td>
                                                <td class="whitespace-nowrap">
                                                    <a class="underline font-semibold" href="{{ route('scans.show', $occ->scan_id) }}">Buka bukti scan #{{ $occ->scan_id }} →</a>
                                                </td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>
                        @endif
                    </div>
                @endif

                @if ($filter->includesAvailability())
                    <div class="space-y-2 border-t border-zinc-200/80 pt-3 dark:border-zinc-800">
                        <h3 class="m-0 text-sm font-bold">Pemeriksaan Ketersediaan Akses ({{ $dayDetail['availability_checks']->count() }})</h3>
                        @if ($dayDetail['availability_checks']->isEmpty())
                            <p class="m-0 text-xs text-zinc-500 dark:text-zinc-400">Tidak ada pemeriksaan ketersediaan akses pada tanggal ini.</p>
                        @else
                            <div class="overflow-x-auto">
                                <table class="w-full text-left text-xs">
                                    <thead>
                                        <tr class="border-b border-zinc-300/70 uppercase text-zinc-500 dark:border-zinc-700 dark:text-zinc-400">
                                            <th>Waktu (WIB)</th><th>Target &amp; URL</th><th>Klasifikasi</th><th>HTTP / Percobaan</th><th>Catatan</th><th>Tautan</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        @foreach ($dayDetail['availability_checks'] as $chk)
                                            <tr class="border-t border-zinc-200 align-top dark:border-zinc-800">
                                                <td class="whitespace-nowrap font-mono">{{ ($chk->finished_at ?? $chk->created_at)?->copy()->timezone(\App\Reports\ReportFilter::TIMEZONE)->format('H:i:s') }} WIB</td>
                                                <td class="break-all font-mono">{{ $chk->target_url }}</td>
                                                <td class="whitespace-nowrap">
                                                    <span class="td-pill {{ $availPillClass($chk->classification) }}">
                                                        {{ \App\Reports\ScanReportQuery::availabilityClassificationLabel($chk->classification) }}
                                                    </span>
                                                </td>
                                                <td class="whitespace-nowrap">{{ $chk->http_status !== null ? 'HTTP '.$chk->http_status : ($chk->error_type ?: '-') }} · {{ $chk->attempt_count }}/{{ $chk->max_attempts }}x</td>
                                                <td>{{ $chk->reason ?: $chk->in_app_notice ?: '-' }}</td>
                                                <td class="whitespace-nowrap">
                                                    <a class="underline font-semibold" href="{{ route('targets.show', $chk->target_id) }}">Detail target →</a>
                                                    @if ($chk->scan_id)
                                                        · <a class="underline" href="{{ route('scans.show', $chk->scan_id) }}">Scan #{{ $chk->scan_id }}</a>
                                                    @endif
                                                </td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>
                        @endif
                    </div>
                @endif

                @if ($filter->includesCertificate())
                    <div class="space-y-2 border-t border-zinc-200/80 pt-3 dark:border-zinc-800">
                        <h3 class="m-0 text-sm font-bold">Pemeriksaan Sertifikat SSL/TLS ({{ $dayDetail['certificate_checks']->count() }})</h3>
                        @if ($dayDetail['certificate_checks']->isEmpty())
                            <p class="m-0 text-xs text-zinc-500 dark:text-zinc-400">Tidak ada pemeriksaan sertifikat SSL/TLS pada tanggal ini.</p>
                        @else
                            <div class="overflow-x-auto">
                                <table class="w-full text-left text-xs">
                                    <thead>
                                        <tr class="border-b border-zinc-300/70 uppercase text-zinc-500 dark:border-zinc-700 dark:text-zinc-400">
                                            <th>Waktu (WIB)</th><th>Hostname</th><th>Klasifikasi</th><th>Sisa Hari</th><th>Host / Chain</th><th>Catatan</th><th>Tautan</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        @foreach ($dayDetail['certificate_checks'] as $cert)
                                            <tr class="border-t border-zinc-200 align-top dark:border-zinc-800">
                                                <td class="whitespace-nowrap font-mono">{{ ($cert->checked_at ?? $cert->finished_at ?? $cert->created_at)?->copy()->timezone(\App\Reports\ReportFilter::TIMEZONE)->format('H:i:s') }} WIB</td>
                                                <td class="font-mono">{{ $cert->host_snapshot }}:443</td>
                                                <td class="whitespace-nowrap">
                                                    <span class="td-pill {{ $certPillClass($cert->classification) }}">
                                                        {{ \App\Reports\ScanReportQuery::certificateClassificationLabel($cert->classification) }}
                                                    </span>
                                                </td>
                                                <td class="whitespace-nowrap">{{ $cert->days_remaining !== null ? $cert->days_remaining.' hari' : '-' }}</td>
                                                <td class="whitespace-nowrap">
                                                    {{ $cert->hostname_matches === true ? 'Cocok' : ($cert->hostname_matches === false ? 'Mismatch' : 'Belum pasti') }} /
                                                    {{ $cert->chain_valid === true ? 'Valid' : ($cert->chain_valid === false ? 'Tidak valid' : 'Belum pasti') }}
                                                </td>
                                                <td>{{ $cert->reason ?: ($cert->failure_code ?: '-') }}</td>
                                                <td class="whitespace-nowrap">
                                                    <a class="underline font-semibold" href="{{ route('targets.show', $cert->target_id) }}">Detail target →</a>
                                                    @if ($cert->scan_id)
                                                        · <a class="underline" href="{{ route('scans.show', $cert->scan_id) }}">Scan #{{ $cert->scan_id }}</a>
                                                    @endif
                                                </td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>
                        @endif
                    </div>
                @endif
            </section>
        @endif

        {{-- Full Period Detailed Tables (hidden when drilling down into a specific day to keep evidence focused) --}}
        @if ($dayDetail === null)
        @if (! $hasAnyRecordsForActiveType)
            <div class="sch-empty">Tidak ada data untuk filter ini.</div>
        @else
            @if ($filter->includesJudol() && $findingsPage && $occurrencesPage && ($dataset['metrics']['new_findings'] > 0 || $dataset['metrics']['occurrences'] > 0))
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
                                @forelse ($findingsPage as $finding)
                                    <tr class="border-t border-zinc-200 dark:border-zinc-800">
                                        <td class="font-mono">{{ $finding->id }}</td>
                                        <td class="font-mono">{{ $finding->target?->host ?? 'Tidak tersedia' }}</td>
                                        <td>{{ $finding->category }}</td>
                                        <td>{{ $finding->severity }}</td>
                                        <td>{{ $finding->review_status }}</td>
                                        <td class="font-mono text-xs">{{ $finding->first_seen_at?->utc()->toIso8601String() }}</td>
                                    </tr>
                                @empty
                                    <tr><td colspan="6" class="text-xs text-zinc-500">Tidak ada temuan baru (hanya kemunculan ulang dari temuan lama).</td></tr>
                                @endforelse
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
                                        <td class="font-mono"><a class="underline" href="{{ route('scans.show', $occurrence->scan_id) }}">#{{ $occurrence->scan_id }}</a></td>
                                        <td>{{ $occurrence->observation?->identity ?? 'Tidak terhubung' }}</td>
                                        <td>{{ $occurrence->observation?->selected_text_snippet ?? $occurrence->evidence_snippet ?? 'Tidak tersedia' }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                    <div class="mt-3">{{ $occurrencesPage->withQueryString()->links() }}</div>
                </section>
            @endif

            @if ($filter->includesAvailability() && $availabilityPage && $availabilityPage->total() > 0)
                <section class="td-panel">
                    <div class="td-panel-head">
                        <div>
                            <h2>Daftar Pemeriksaan Ketersediaan Akses</h2>
                            <p>Menampilkan halaman {{ $availabilityPage->currentPage() }} dari {{ $availabilityPage->lastPage() }}; total {{ $availabilityPage->total() }} cek.</p>
                        </div>
                    </div>
                    <div class="overflow-x-auto">
                        <table class="w-full text-left text-sm">
                            <thead>
                                <tr class="border-b border-zinc-300/70 text-xs uppercase text-zinc-500 dark:border-zinc-700 dark:text-zinc-400">
                                    <th>Waktu (WIB)</th><th>Target &amp; URL</th><th>Klasifikasi</th><th>HTTP / Percobaan</th><th>Catatan</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($availabilityPage as $chk)
                                    <tr class="border-t border-zinc-200 align-top dark:border-zinc-800">
                                        <td class="whitespace-nowrap font-mono text-xs">{{ ($chk->finished_at ?? $chk->created_at)?->copy()->timezone(\App\Reports\ReportFilter::TIMEZONE)->format('d/m/Y H:i') }} WIB</td>
                                        <td class="break-all font-mono text-xs"><a class="underline" href="{{ route('targets.show', $chk->target_id) }}">{{ $chk->target_url }}</a></td>
                                        <td class="whitespace-nowrap"><span class="td-pill {{ $availPillClass($chk->classification) }}">{{ \App\Reports\ScanReportQuery::availabilityClassificationLabel($chk->classification) }}</span></td>
                                        <td class="whitespace-nowrap text-xs">{{ $chk->http_status !== null ? 'HTTP '.$chk->http_status : ($chk->error_type ?: '-') }} · {{ $chk->attempt_count }}/{{ $chk->max_attempts }}x</td>
                                        <td class="text-xs">{{ $chk->reason ?: $chk->in_app_notice ?: '-' }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                    <div class="mt-3">{{ $availabilityPage->withQueryString()->links() }}</div>
                </section>
            @endif

            @if ($filter->includesCertificate() && $certificatePage && $certificatePage->total() > 0)
                <section class="td-panel">
                    <div class="td-panel-head">
                        <div>
                            <h2>Daftar Pemeriksaan Sertifikat SSL/TLS</h2>
                            <p>Menampilkan halaman {{ $certificatePage->currentPage() }} dari {{ $certificatePage->lastPage() }}; total {{ $certificatePage->total() }} cek.</p>
                        </div>
                    </div>
                    <div class="overflow-x-auto">
                        <table class="w-full text-left text-sm">
                            <thead>
                                <tr class="border-b border-zinc-300/70 text-xs uppercase text-zinc-500 dark:border-zinc-700 dark:text-zinc-400">
                                    <th>Waktu (WIB)</th><th>Hostname</th><th>Klasifikasi</th><th>Sisa Hari</th><th>Host / Chain</th><th>Catatan</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($certificatePage as $cert)
                                    <tr class="border-t border-zinc-200 align-top dark:border-zinc-800">
                                        <td class="whitespace-nowrap font-mono text-xs">{{ ($cert->checked_at ?? $cert->finished_at ?? $cert->created_at)?->copy()->timezone(\App\Reports\ReportFilter::TIMEZONE)->format('d/m/Y H:i') }} WIB</td>
                                        <td class="font-mono text-xs"><a class="underline" href="{{ route('targets.show', $cert->target_id) }}">{{ $cert->host_snapshot }}:443</a></td>
                                        <td class="whitespace-nowrap"><span class="td-pill {{ $certPillClass($cert->classification) }}">{{ \App\Reports\ScanReportQuery::certificateClassificationLabel($cert->classification) }}</span></td>
                                        <td class="whitespace-nowrap text-xs">{{ $cert->days_remaining !== null ? $cert->days_remaining.' hari' : '-' }}</td>
                                        <td class="whitespace-nowrap text-xs">
                                            {{ $cert->hostname_matches === true ? 'Cocok' : ($cert->hostname_matches === false ? 'Mismatch' : 'Belum pasti') }} /
                                            {{ $cert->chain_valid === true ? 'Valid' : ($cert->chain_valid === false ? 'Tidak valid' : 'Belum pasti') }}
                                        </td>
                                        <td class="text-xs">{{ $cert->reason ?: ($cert->failure_code ?: '-') }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                    <div class="mt-3">{{ $certificatePage->withQueryString()->links() }}</div>
                </section>
            @endif
        @endif
        @endif
    </div>
</x-layouts::app>
