<x-layouts::app title="Ringkasan">
@php
    $statuses = ['completed'=>'Selesai', 'partial'=>'Parsial', 'failed'=>'Gagal', 'running'=>'Berjalan', 'queued'=>'Dalam antrean', 'cancelled'=>'Dibatalkan'];
    $reviews = ['needs_review'=>'Perlu ditinjau', 'confirmed'=>'Dikonfirmasi', 'dismissed'=>'Ditolak', 'resolved'=>'Diselesaikan'];
    $total = $todayCounts->sum();
    $offset = 0;
@endphp
<div class="bento">
    <section class="tile intro">
        <div class="kicker"><span class="indicator"></span> {{ ! empty($isPublicDataset) ? 'Dataset publik terbatas' : 'Simulasi lokal' }}</div>
        <h1>Ringkasan <br>operator</h1><p class="sub">Halo, {{ auth()->user()->name }}.</p>
        <div class="intro-foot"><p>Beranda · Dua identitas<br>Jadwal {{ config('fixture-scheduler.enabled') ? 'diaktifkan di konfigurasi' : 'dinonaktifkan' }}</p>
            <a class="action" href="{{ route('targets.create') }}">+ Tambah target</a>
        </div>
    </section>
    <section class="tile meter">
        <h2 class="kicker">Pemeriksaan hari ini</h2><div class="big">{{ $total }}</div><p class="sub">{{ $day->format('d.m.Y') }} · WIB</p>
        <svg class="arc" viewBox="0 0 200 107" aria-hidden="true">
            <path d="M 8 99 A 92 92 0 0 1 192 99" pathLength="100" class="track" />
            @foreach ($todayCounts as $status => $count)
                @php $width = 100 * $count / $total; @endphp
                <path class="state-{{ $status }}" d="M 8 99 A 92 92 0 0 1 192 99" pathLength="100" stroke-dasharray="{{ $width }} {{ 100-$width }}" stroke-dashoffset="{{ -$offset }}" />
                @php $offset += $width; @endphp
            @endforeach
        </svg>
        <div class="legend">@forelse ($todayCounts as $status => $count)
            <span><i class="state-{{ $status }}"></i>{{ $statuses[$status] ?? $status }} · {{ $count }}</span>
        @empty<span>Belum ada scan yang dimulai hari ini.</span>@endforelse</div>
    </section>
    <section class="tile queue">
        <div class="tile-head"><h2>Perlu ditinjau</h2><span @class(['number', 'has-findings' => $reviewCount > 0])>{{ $reviewCount }}</span></div>
        <div class="tile-scroll" tabindex="0" aria-label="Daftar temuan perlu ditinjau">
        @forelse ($findings as $finding)
            <article class="entry"><div><strong>{{ $finding->target->host }}</strong>
                <p>{{ Str::limit($finding->latestOccurrence?->evidence_snippet ?: $finding->category, 160) }}</p>
                <small>{{ $finding->last_seen_at?->timezone('Asia/Jakarta')->format('d/m/Y H.i') }} WIB</small></div>
                @if ($finding->latestOccurrence)<a class="jump" href="{{ route('scans.show', $finding->latestOccurrence->scan_id) }}">Buka bukti →</a>@endif
            </article>
        @empty<div class="empty"><flux:icon.inbox aria-hidden="true" /><p>Belum ada temuan yang perlu ditinjau.</p></div>@endforelse
        @if ($reviewCount > $findings->count())<small>{{ $findings->count() }} temuan terbaru dari {{ $reviewCount }}.</small>@endif
        </div>
    </section>
    <section class="tile target-map">
        <div class="tile-head"><h2>Target terdaftar</h2><a class="jump" href="{{ route('targets.index') }}">Semua target →</a></div>
        <div class="target-overview">
            <div class="target-summary">
                <div class="target-total">
                    <div class="big">{{ $targetCount }}</div>
                    <p class="sub">{{ $activeCount }} aktif · {{ $targetCount - $activeCount }} nonaktif</p>
                </div>
                <ul class="cat-legend tile-scroll" tabindex="0" aria-label="Ringkasan kategori Layanan Publik">
                    @foreach ($categoryBreakdown as $cat)
                        <li @class(['cat-row', 'is-zero' => $cat['count'] === 0])>
                            <span class="cat-swatch" style="background: {{ $cat['color'] }}" aria-hidden="true"></span>
                            <span class="cat-label" title="{{ $cat['label'] }}">{{ $cat['label'] }}</span>
                            <span class="cat-count">{{ $cat['count'] }}</span>
                            <span class="cat-pct">{{ $cat['percent'] }}%</span>
                        </li>
                    @endforeach
                </ul>
            </div>
            <div class="target-showcase">
                <div class="hosts hosts-bento tile-scroll" tabindex="0" aria-label="Daftar target terdaftar">
                    @forelse ($targets as $target)
                        @php
                            $scan = $target->latestScan;
                            $catMeta = $target->serviceCategoryMeta();
                        @endphp
                        <a class="host host-mini" href="{{ route('targets.show', $target) }}" title="{{ $target->displayName() }} · {{ $catMeta['label'] }}">
                            <div class="host-mini-top">
                                <span class="host-mini-state">{{ $scan ? ($statuses[$scan->status] ?? $scan->status) : 'Belum dipindai' }}</span>
                                <span class="cat-dot" style="background: {{ $catMeta['color'] }}" aria-label="{{ $catMeta['label'] }}"></span>
                            </div>
                            <div class="host-mini-bottom">
                                <strong>{{ $target->displayName() }}</strong>
                                <small>{{ $target->host }}</small>
                            </div>
                        </a>
                    @empty
                        <div class="empty"><p>Belum ada target terdaftar.</p><a class="jump" href="{{ route('targets.create') }}">Tambah target pertama →</a></div>
                    @endforelse
                </div>
                <div class="cat-bar" role="img" aria-label="Proporsi kategori target terdaftar">
                    @forelse ($categoryBarSegments as $seg)
                        <span class="cat-bar-seg" style="width: {{ number_format($seg['exact_percent'], 3, '.', '') }}%; background: {{ $seg['color'] }}" title="{{ $seg['label'] }}: {{ $seg['count'] }} ({{ $seg['percent'] }}%)"></span>
                    @empty
                        <span class="cat-bar-empty"></span>
                    @endforelse
                </div>
            </div>
        </div>
    </section>
    <section class="tile stream"><div class="tile-head"><h2>Aktivitas terbaru</h2><flux:icon.clock aria-hidden="true" /></div>
        <div class="tile-scroll" tabindex="0" aria-label="Daftar aktivitas terbaru">
        @forelse ($activity as $event)
            <div class="entry"><div><small>{{ $event->created_at?->timezone('Asia/Jakarta')->format('d/m H.i') }} WIB</small>
                @if ($event instanceof \App\Models\Scan)
                    <strong><a href="{{ route('scans.show', $event) }}">{{ $event->target->host }} →</a></strong>
                    <p>Scan {{ $event->trigger === 'scheduled' ? 'terjadwal' : 'manual' }} · {{ $statuses[$event->status] ?? $event->status }}</p>
                @else
                    <strong><a href="{{ route('targets.show', $event->finding->target) }}">{{ $event->finding->target->host }} →</a></strong>
                    <p>Tinjauan · {{ $reviews[$event->to_status] ?? $event->to_status }}</p>
                @endif
            </div></div>
        @empty<div class="empty"><p>Riwayat akan muncul setelah pemeriksaan atau tinjauan pertama.</p></div>@endforelse
        </div>
    </section>
</div>
</x-layouts::app>
