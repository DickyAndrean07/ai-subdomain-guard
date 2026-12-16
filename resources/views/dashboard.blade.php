<x-layouts::app title="Ringkasan">
@php
    $todayTotal = (int) $todayCounts->sum();
    $dialStops = [
        'left' => [
            'value' => $todayTotal,
            'unit' => 'Scan Hari Ini',
            'offset' => 0,
            'color' => '#ef5ce8',
        ],
        'center' => [
            'value' => (int) $totalScans,
            'unit' => 'Total Pemeriksaan',
            'offset' => -32,
            'color' => 'url(#meterGrad)',
        ],
        'right' => [
            'value' => (int) $completedScans,
            'unit' => 'Scan Selesai Penuh',
            'offset' => -64,
            'color' => '#18d88a',
        ],
    ];
@endphp
<div class="bento" data-bento-preload>
    <section class="tile intro">
        @if (empty($isPublicDataset))
            <div class="kicker"><span class="indicator"></span> Simulasi lokal</div>
        @endif
        <h1>Ringkasan <br>operator</h1><p class="sub">Halo, {{ auth()->user()->name }}.</p>
        <div class="intro-foot"><p data-terminal-reveal>Beranda · Dua identitas<br>Jadwal {{ config('fixture-scheduler.enabled') ? 'diaktifkan di konfigurasi' : 'dinonaktifkan' }}</p>
            <a class="action" href="{{ route('targets.create') }}">+ Tambah target</a>
        </div>
    </section>
    <section class="tile meter meter-dial" data-meter-dial data-dial-state="center" data-stops='@json($dialStops)'>
        <h2 class="kicker"><span class="meter-kicker-icon" aria-hidden="true">◔</span> Pemeriksaan</h2>
        <div class="meter-readout">
            <div class="big" data-meter-value data-roll-number="{{ (int) $totalScans }}" data-roll-delay="280">{{ number_format($totalScans) }}</div>
            <p class="sub" data-meter-unit>Total Pemeriksaan</p>
        </div>
        <div class="dial-stage">
            <svg class="dial-svg" viewBox="0 0 320 150" role="group" aria-label="Ringkasan interaktif pemeriksaan: Hari ini, Total, dan Selesai">
                <defs>
                    <linearGradient id="meterGrad" x1="0%" y1="0%" x2="100%" y2="0%">
                        <stop offset="0%" stop-color="#ef5ce8" />
                        <stop offset="52%" stop-color="#6ee7b7" />
                        <stop offset="100%" stop-color="#18d88a" />
                    </linearGradient>
                    <radialGradient id="dialGlow" cx="50%" cy="100%" r="76%">
                        <stop offset="0%" stop-color="#ffffff" stop-opacity=".12" />
                        <stop offset="62%" stop-color="#ffffff" stop-opacity=".03" />
                        <stop offset="100%" stop-color="#ffffff" stop-opacity="0" />
                    </radialGradient>
                </defs>
                <path d="M -2 174 A 162 162 0 0 1 322 174 Z" fill="url(#dialGlow)" />
                <path d="M -2 174 A 162 162 0 0 1 322 174" pathLength="100" class="dial-track" />
                <path d="M 18 174 A 142 142 0 0 1 302 174" class="dial-inner-ring" />
                <path d="M -2 174 A 162 162 0 0 1 322 174" pathLength="100" class="dial-active" data-dial-arc stroke-dasharray="36 64" stroke-dashoffset="-32" />

                <g class="dial-stop" data-dial-trigger="left" tabindex="0" role="button" aria-label="Scan hari ini: {{ $todayTotal }}">
                    <circle cx="64" cy="104" r="28" fill="transparent" />
                    <circle cx="64" cy="104" r="4.5" class="dial-dot" data-dial-dot="left" />
                </g>
                <g class="dial-stop is-active" data-dial-trigger="center" tabindex="0" role="button" aria-label="Total pemeriksaan: {{ $totalScans }}">
                    <circle cx="160" cy="58" r="30" fill="transparent" />
                    <circle cx="160" cy="58" r="5.2" class="dial-dot" data-dial-dot="center" />
                </g>
                <g class="dial-stop" data-dial-trigger="right" tabindex="0" role="button" aria-label="Scan selesai penuh: {{ $completedScans }}">
                    <circle cx="256" cy="104" r="28" fill="transparent" />
                    <circle cx="256" cy="104" r="4.5" class="dial-dot" data-dial-dot="right" />
                </g>
            </svg>
            <div class="meter-foot">
                <button type="button" class="meter-meta meter-meta-left" data-dial-trigger="left">
                    <span class="meter-meta-num" data-roll-number="{{ $todayTotal }}" data-roll-delay="440">{{ $todayTotal }}</span>
                    <span><strong>HARI INI</strong><small>{{ $day->format('d.m.Y') }} WIB</small></span>
                </button>
                <button type="button" class="meter-meta meter-meta-right" data-dial-trigger="right">
                    <span><strong>SELESAI</strong><small>Status completed</small></span>
                    <span class="meter-meta-num" data-roll-number="{{ (int) $completedScans }}" data-roll-delay="520">{{ $completedScans }}</span>
                </button>
            </div>
        </div>
    </section>
    <section class="tile queue" data-queue-scope>
        <div class="tile-head">
            <h2>Perlu ditinjau</h2>
            <div class="queue-head-meta">
                <a class="jump queue-wa-cfg" href="{{ route('contacts.edit') }}">Contacts</a>
                <span @class(['number', 'has-findings' => $attentionCount > 0]) data-roll-number="{{ (int) $attentionCount }}" data-roll-delay="380">{{ $attentionCount }}</span>
            </div>
        </div>
        @if (session('status'))
            <p role="status" class="my-2 rounded border border-emerald-500/40 bg-emerald-500/10 px-3 py-1.5 text-xs text-emerald-200">{{ session('status') }}</p>
        @endif
        @if ($attentionCount > 0)
            <div class="queue-filters" role="group" aria-label="Filter jalur perlu ditinjau" data-queue-filters>
                <button type="button" class="queue-filter-btn is-active" data-queue-filter="all" aria-pressed="true">Semua ({{ $attentionCount }})</button>
                <button type="button" class="queue-filter-btn" data-queue-filter="judol" aria-pressed="false"><span class="queue-dot is-judol" aria-hidden="true"></span>Judol ({{ $attentionCounts['judol'] }})</button>
                <button type="button" class="queue-filter-btn" data-queue-filter="availability" aria-pressed="false"><span class="queue-dot is-availability" aria-hidden="true"></span>Akses ({{ $attentionCounts['availability'] }})</button>
                <button type="button" class="queue-filter-btn" data-queue-filter="certificate" aria-pressed="false"><span class="queue-dot is-certificate" aria-hidden="true"></span>SSL ({{ $attentionCounts['certificate'] }})</button>
            </div>
        @endif
        <div class="tile-scroll" tabindex="0" aria-label="Daftar temuan perlu ditinjau">
        @forelse ($attentionItems as $item)
            <article class="entry" data-attention-item="{{ $item['type'] }}" style="--stagger-i: {{ min($loop->index, 12) }}">
                <div class="min-w-0 flex-1">
                    <div class="entry-top">
                        <span class="queue-badge {{ $item['badge_class'] }}">{{ $item['badge'] }}</span>
                        <strong>{{ $item['host'] }}</strong>
                    </div>
                    <p>{{ $item['summary'] }}</p>
                    <small>{{ $item['time_wib'] }}</small>
                </div>
                <div class="entry-actions">
                    @if ($item['detail_url'])
                        <a class="jump" href="{{ $item['detail_url'] }}">{{ $item['detail_label'] }}</a>
                    @endif
                    @if (! empty($item['redirect_action']))
                        <form method="POST" action="{{ $item['redirect_action']['url'] }}" class="inline">
                            @csrf
                            <input type="hidden" name="version" value="{{ $item['redirect_action']['version'] }}">
                            <input type="hidden" name="scan_id" value="{{ $item['redirect_action']['scan_id'] }}">
                            <input type="hidden" name="return_to" value="dashboard">
                            <button type="submit" class="wa-link is-action" title="Perbarui path target ke {{ $item['redirect_action']['path'] }}">{{ $item['redirect_action']['label'] }}</button>
                        </form>
                    @elseif (! $item['can_report_wa'])
                        <span class="wa-link is-setup">Perlu cek manual</span>
                    @elseif ($item['wa_url'])
                        <a class="wa-link" href="{{ $item['wa_url'] }}" target="_blank" rel="noopener noreferrer" title="Laporkan ke {{ $item['wa_division'] }} via WhatsApp">Lapor WA →</a>
                    @else
                        <a class="wa-link is-setup" href="{{ route('contacts.edit') }}" title="Nomor WhatsApp {{ $item['wa_division'] }} belum diatur">Contacts</a>
                    @endif
                    @if (! empty($item['mute_action']))
                        <form method="POST" action="{{ route('attention-mutes.store') }}" class="inline">
                            @csrf
                            <input type="hidden" name="target_id" value="{{ $item['mute_action']['target_id'] }}">
                            <input type="hidden" name="incident_type" value="{{ $item['mute_action']['incident_type'] }}">
                            <input type="hidden" name="condition_key" value="{{ $item['mute_action']['condition_key'] }}">
                            <button type="submit" class="wa-link is-setup" title="Tandai kondisi ini sudah dicek & bisukan dari Perlu ditinjau serta Telegram">Bisukan</button>
                        </form>
                    @endif
                </div>
            </article>
        @empty
            <div class="empty"><flux:icon.inbox aria-hidden="true" /><p>Belum ada temuan yang perlu ditinjau.</p></div>
        @endforelse
        <p class="queue-filter-empty hidden" hidden data-queue-filter-empty role="status">Tidak ada item pada kategori ini.</p>
        @if ($reviewCount > $findings->count())<small>{{ $findings->count() }} temuan judol terbaru dari {{ $reviewCount }}.</small>@endif
        </div>
    </section>
    <section class="tile target-map">
        <div class="tile-head"><h2>Target terdaftar</h2><a class="jump" href="{{ route('targets.index') }}">Semua target →</a></div>
        <div class="target-overview" data-category-scope>
            <div class="target-summary">
                <div class="target-total">
                    <div class="big" data-roll-number="{{ (int) $targetCount }}" data-roll-delay="480">{{ $targetCount }}</div>
                    <p class="sub">{{ $activeCount }} aktif · {{ $targetCount - $activeCount }} nonaktif</p>
                </div>
                <ul class="cat-legend tile-scroll" tabindex="0" aria-label="Ringkasan kategori Layanan Publik">
                    @foreach ($categoryBreakdown as $cat)
                        <li @class(['cat-row', 'is-zero' => $cat['count'] === 0]) data-cat-row="{{ $cat['key'] }}" style="--cat-color: {{ $cat['color'] }}; --stagger-i: {{ min($loop->index, 12) }}" tabindex="0">
                            <span class="cat-swatch" style="background: {{ $cat['color'] }}" aria-hidden="true"></span>
                            <span class="cat-label" title="{{ $cat['label'] }}">{{ $cat['label'] }}</span>
                            <span class="cat-count">{{ $cat['count'] }}</span>
                        </li>
                    @endforeach
                </ul>
            </div>
            <div class="target-showcase">
                <div class="hosts hosts-bento tile-scroll" tabindex="0" aria-label="Daftar target terdaftar">
                    @forelse ($targets as $target)
                        @php
                            $catMeta = $target->serviceCategoryMeta();
                            $hoverSummary = $targetHoverSummaries[$target->id] ?? null;
                        @endphp
                        <a class="host host-mini" href="{{ route('targets.show', $target) }}" data-cat-card="{{ $catMeta['key'] }}" @if ($hoverSummary) data-host-summary="{{ json_encode($hoverSummary, JSON_UNESCAPED_UNICODE) }}" @endif style="--cat-color: {{ $catMeta['color'] }}; --stagger-i: {{ min($loop->index, 14) }}" aria-label="{{ $target->displayName() }} ({{ $target->host }})">
                            <div class="host-mini-top">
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
                        <span class="cat-bar-seg" data-cat-seg="{{ $seg['key'] }}" style="width: {{ number_format($seg['exact_percent'], 3, '.', '') }}%; background: {{ $seg['color'] }}; --cat-color: {{ $seg['color'] }}; --stagger-i: {{ min($loop->index, 10) }}" title="{{ $seg['label'] }}: {{ $seg['count'] }}"></span>
                    @empty
                        <span class="cat-bar-empty"></span>
                    @endforelse
                </div>
            </div>
        </div>
    </section>
    <div class="host-spotlight" data-host-spotlight aria-hidden="true"></div>
</div>
</x-layouts::app>
