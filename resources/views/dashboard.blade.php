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
        <div class="target-body"><div><div class="big">{{ $targetCount }}</div><p class="sub">{{ $activeCount }} aktif<br>{{ $targetCount-$activeCount }} nonaktif</p></div>
        <div class="hosts tile-scroll" tabindex="0" aria-label="Daftar target terdaftar">@forelse ($targets as $target)
            @php
                $scan = $target->latestScan;
                $analysis = $scan?->observations->pluck('analysis_status') ?? collect();
                $assessment = match (true) {
                    $analysis->contains('suspicious_content') => 'Indikasi konten',
                    $analysis->count() === 2 && $analysis->every(fn ($v) => $v === 'no_signal') => 'Tanpa sinyal di beranda',
                    default => 'Belum dapat disimpulkan',
                };
            @endphp
            <a class="host" href="{{ route('targets.show', $target) }}">
                <x-target-state :active="$target->is_active" />
                <strong>{{ $target->host }}</strong>
                @if ($target->label)<span>{{ $target->label }}</span>@endif
                <span>{{ $scan ? ($statuses[$scan->status] ?? $scan->status) : 'Belum dipindai' }}</span>
                @if ($scan)<span>{{ $assessment }}</span>@if($scan->started_at)<small>{{ $scan->started_at->timezone('Asia/Jakarta')->format('d/m H.i') }} WIB</small>@endif @endif
            </a>
        @empty<div class="empty"><p>Belum ada target terdaftar.</p><a class="jump" href="{{ route('targets.create') }}">Tambah target pertama →</a></div>@endforelse
        </div></div>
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
