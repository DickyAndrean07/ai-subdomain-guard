<x-layouts::app title="Detail target">
    @php
        $categoryMeta = $target->serviceCategoryMeta();

        $statusIdLabel = static fn (string $status): string => match ($status) {
            'queued' => 'Dalam antrean',
            'running' => 'Sedang berjalan',
            'completed' => 'Selesai',
            'cancelled' => 'Dibatalkan',
            'failed' => 'Gagal',
            default => $status,
        };

        $availPillState = static function (?string $classification, string $status): string {
            if (in_array($status, ['queued', 'running'], true)) {
                return 'sky';
            }

            return match ($classification) {
                'responding' => 'ok',
                'responding_with_error' => 'warn',
                'unreachable_from_probe' => 'danger',
                default => 'none',
            };
        };

        $certPillState = static function (?string $classification, string $status): string {
            if (in_array($status, ['queued', 'running'], true)) {
                return 'sky';
            }

            return match ($classification) {
                'valid' => 'ok',
                'expiring_soon' => 'warn',
                'invalid' => 'danger',
                default => 'none',
            };
        };

        $sidebarAvailLabel = 'Belum dicek';
        $sidebarAvailState = 'none';
        if ($latestAvailabilityCheck) {
            $sidebarAvailState = $availPillState($latestAvailabilityCheck->classification, $latestAvailabilityCheck->status);
            $sidebarAvailLabel = in_array($latestAvailabilityCheck->status, ['queued', 'running'], true)
                ? $statusIdLabel($latestAvailabilityCheck->status)
                : ($latestAvailabilityCheck->http_status !== null
                    ? $latestAvailabilityCheck->classificationLabel().' · '.$latestAvailabilityCheck->http_status
                    : $latestAvailabilityCheck->classificationLabel());
        }

        $sidebarCertLabel = 'Belum dicek';
        $sidebarCertState = 'none';
        if ($latestCertificateCheck) {
            $sidebarCertState = $certPillState($latestCertificateCheck->classification, $latestCertificateCheck->status);
            $sidebarCertLabel = in_array($latestCertificateCheck->status, ['queued', 'running'], true)
                ? $statusIdLabel($latestCertificateCheck->status)
                : ($latestCertificateCheck->days_remaining !== null
                    ? $latestCertificateCheck->classificationLabel().' · '.$latestCertificateCheck->days_remaining.' hr'
                    : $latestCertificateCheck->classificationLabel());
        }
    @endphp

    <div class="td-page p-4">
        {{-- Top Banner --}}
        <div class="section-banner">
            <div class="min-w-0 flex-1">
                <p class="kicker">
                    <a class="underline" href="{{ route('targets.index') }}">← Daftar target</a>
                    · {{ $categoryMeta['label'] }}
                </p>
                <h1>{{ $target->displayName() }}</h1>
                <div class="td-banner-meta">
                    <span>{{ $target->host }}</span>
                    <x-target-state :active="$target->is_active" />
                </div>
            </div>

            <div class="td-banner-actions">
                @if ($isPublicDataset && $target->is_active && $targetInPublicScope && $publicPreSessionIssues === [] && $idlePageCount > 0)
                    @if ($activePublicSession)
                        <form method="POST" action="{{ route('targets.scans.public-all', $target) }}"
                              onsubmit="if(!confirm('Antrekan scan terpadu untuk {{ $idlePageCount }} halaman terdaftar pada {{ $target->host }}? (Maks 2 GET per halaman untuk indikasi judol &amp; ketersediaan akses dan 1 koneksi SSL/TLS sekali untuk host {{ $target->host }})')){return false;} const b=this.querySelector('button[type=submit]'); if(b){b.disabled=true; b.textContent='Mengantrekan...';}">
                            @csrf
                            <button type="submit" class="action">
                                Scan semua halaman terdaftar ({{ $idlePageCount }} halaman)
                            </button>
                        </form>
                    @else
                        <button type="button"
                                class="action"
                                data-open-scan-dialog
                                data-scan-action="{{ route('targets.scans.public-all', $target) }}"
                                data-scan-mode="all"
                                data-scan-path=""
                                data-scan-summary="Scan semua halaman terdaftar ({{ $idlePageCount }} halaman pada {{ $target->host }})"
                                data-scan-budget="Maks {{ $idlePageCount * 2 }} GET ({{ $idlePageCount }} halaman × maks 2 GET indikasi judol &amp; ketersediaan akses) + 1 koneksi SSL/TLS port 443 sekali untuk host {{ $target->host }}.">
                            Scan semua halaman terdaftar ({{ $idlePageCount }} halaman)
                        </button>
                    @endif
                @endif
                <a class="td-btn-dark" href="{{ route('targets.edit', $target) }}">Edit target</a>
            </div>
        </div>

        {{-- Flash & Validation Feedback --}}
        @if (session('status'))
            <p role="status" class="rounded border border-emerald-500/50 bg-emerald-500/10 p-3 text-sm">{{ session('status') }}</p>
        @endif
        @error('version') <p role="alert" class="rounded border border-red-500/50 bg-red-500/10 p-3 text-sm text-red-700 dark:text-red-300">{{ $message }}</p> @enderror
        @error('path') <p role="alert" class="rounded border border-red-500/50 bg-red-500/10 p-3 text-sm text-red-700 dark:text-red-300">{{ $message }}</p> @enderror
        @error('page_path') <p role="alert" class="rounded border border-red-500/50 bg-red-500/10 p-3 text-sm text-red-700 dark:text-red-300">{{ $message }}</p> @enderror
        @error('scan') <p role="alert" class="rounded border border-red-500/50 bg-red-500/10 p-3 text-sm text-red-700 dark:text-red-300">{{ $message }}</p> @enderror
        @error('availability') <p role="alert" class="rounded border border-red-500/50 bg-red-500/10 p-3 text-sm text-red-700 dark:text-red-300">{{ $message }}</p> @enderror
        @error('certificate') <p role="alert" class="rounded border border-red-500/50 bg-red-500/10 p-3 text-sm text-red-700 dark:text-red-300">{{ $message }}</p> @enderror
        @error('public_session') <p role="alert" class="rounded border border-red-500/50 bg-red-500/10 p-3 text-sm text-red-700 dark:text-red-300">{{ $message }}</p> @enderror

        @if ($redirectSuggestion)
            <section class="flex flex-wrap items-center justify-between gap-3 rounded border border-sky-500/60 bg-sky-50/70 p-4 dark:border-sky-400/40 dark:bg-sky-950/20" aria-labelledby="redirect-suggestion-heading">
                <div class="space-y-1">
                    <h2 id="redirect-suggestion-heading" class="text-sm font-semibold">Saran Halaman Utama dari Redirect Tersimpan</h2>
                    <p class="text-sm">
                        Scan #{{ $redirectSuggestion['scan_id'] }} mencatat HTTP {{ $redirectSuggestion['status'] }} ke
                        <strong><code>{{ $redirectSuggestion['url'] }}</code></strong>
                        <span class="text-xs text-zinc-600 dark:text-zinc-300">(hanya mengubah path, tidak otomatis scan ulang).</span>
                    </p>
                </div>
                <form method="POST" action="{{ route('targets.apply-redirect-path', $target) }}">
                    @csrf
                    <input type="hidden" name="version" value="{{ $target->version }}">
                    <input type="hidden" name="scan_id" value="{{ $redirectSuggestion['scan_id'] }}">
                    <button type="submit" class="rounded border border-sky-600 px-3 py-1.5 text-sm font-medium">Gunakan alamat ini</button>
                </form>
            </section>
        @endif

        {{-- 2-Column Workspace (Option B) --}}
        <div class="td-workspace">
            {{-- Left Dark Sidebar --}}
            <aside class="td-sidebar" aria-label="Ringkasan dan kontrol target">
                <div>
                    <p class="td-sb-title">Ringkasan Cek Terakhir</p>
                    <div class="td-sb-check">
                        <span>Konten / Judol</span>
                        <span class="td-pill is-{{ $judolSummary['state'] }}">{{ $judolSummary['label'] }}</span>
                    </div>
                    <div class="td-sb-check">
                        <span>Akses HTTPS</span>
                        <span class="td-pill is-{{ $sidebarAvailState }}">{{ $sidebarAvailLabel }}</span>
                    </div>
                    <div class="td-sb-check">
                        <span>Sertifikat SSL</span>
                        <span class="td-pill is-{{ $sidebarCertState }}">{{ $sidebarCertLabel }}</span>
                    </div>
                    @if ($judolNeedsReport)
                        <div class="mt-2.5">
                            @if ($judolWaUrl)
                                <a href="{{ $judolWaUrl }}" target="_blank" rel="noopener noreferrer" class="wa-btn is-dark w-full justify-center" title="Laporkan indikasi judol ke {{ $waDivisions['judol'] }} via WhatsApp">
                                    Laporkan Judol via WA →
                                </a>
                            @else
                                <a href="{{ route('contacts.edit') }}" class="td-btn-dark w-full justify-center text-xs">
                                    Atur WA {{ $waDivisions['judol'] }}
                                </a>
                            @endif
                        </div>
                    @endif
                </div>

                <hr class="td-sb-hr">

                <div>
                    <p class="td-sb-title">Identitas Target</p>
                    <dl class="td-sb-kv">
                        <div>
                            <dt>Halaman utama</dt>
                            <dd><code>{{ $target->entryUrl() }}</code> <span style="color:#8f988d;font-size:.72rem">(path: <code>{{ $target->normalizedPath() }}</code>)</span></dd>
                        </div>
                        <div>
                            <dt>Nama layanan</dt>
                            <dd>{{ $target->label ?: '-' }}</dd>
                        </div>
                        <div>
                            <dt>Kategori layanan</dt>
                            <dd class="flex items-center gap-2">
                                <span class="cat-dot" style="background: {{ $categoryMeta['color'] }}" aria-hidden="true"></span>
                                <span>{{ $categoryMeta['label'] }}</span>
                            </dd>
                        </div>
                        @if ($isPublicDataset)
                            <div>
                                <dt>Sesi manual</dt>
                                <dd>
                                    @if ($activePublicSession)
                                        <span class="td-pill is-ok">Aktif s.d. {{ $activePublicSession->ends_at?->timezone('Asia/Jakarta')->format('H:i') ?? '-' }} WIB</span>
                                    @else
                                        <span style="color:#aeb7aa">Belum aktif (aktivasi 1-langkah saat klik Scan)</span>
                                    @endif
                                </dd>
                            </div>
                        @endif
                    </dl>
                </div>

                <hr class="td-sb-hr">

                <div class="td-sb-actions">
                    <a class="td-btn-dark" href="{{ route('targets.edit', $target) }}">Edit metadata &amp; path</a>

                    @if ($isPublicDataset && $activePublicSession)
                        <form method="POST" action="{{ route('public-scan-sessions.revoke', $activePublicSession) }}">
                            @csrf
                            <button type="submit" class="td-btn-dark is-emerald w-full">Akhiri Sesi Sekarang</button>
                        </form>
                    @endif

                    @if ($target->is_active)
                        <form method="POST" action="{{ route('targets.destroy', $target) }}">
                            @csrf @method('DELETE')
                            <input type="hidden" name="version" value="{{ $target->version }}">
                            <button type="submit" class="td-btn-dark is-danger w-full">Arsipkan / nonaktifkan</button>
                        </form>
                    @else
                        <form method="POST" action="{{ route('targets.activate', $target) }}" class="space-y-1.5">
                            @csrf
                            <input type="hidden" name="version" value="{{ $target->version }}">
                            <button type="submit" class="action w-full justify-center">Aktifkan target</button>
                            <p style="font-size:.72rem;color:#aeb7aa;margin:4px 0 0">
                                Target aktif otomatis ikut siklus <a class="underline" style="color:#ceed93" href="{{ route('public-schedule.show') }}">Jadwal Otomatis</a> bila jadwal aktif.
                            </p>
                        </form>
                    @endif
                </div>

                <details class="td-sb-details">
                    <summary>Aturan keamanan &amp; jadwal</summary>
                    <p>
                        Aktivasi adalah status administrasi, bukan izin melakukan crawl. Pemeriksaan memerlukan persetujuan dan kebijakan jaringan terpisah.
                        @if ($isPublicDataset)
                            Cakupan domain resmi: {{ $publicScopeDomains !== [] ? collect($publicScopeDomains)->map(fn (string $d): string => '*.'.$d)->implode(', ') : 'belum dikonfigurasi' }}. Status T05-publik tetap BLOCKED; sesi manual terpisah dari <a class="underline" style="color:#ceed93" href="{{ route('public-schedule.show') }}">Jadwal Otomatis</a>.
                        @endif
                    </p>
                </details>
            </aside>

            {{-- Right Main Workspace --}}
            <div class="td-main">
                {{-- Card 1: Registered Pages (Unified Scan + B03 per URL) --}}
                <section class="td-panel" aria-labelledby="registered-pages-heading">
                    <div class="td-panel-head">
                        <div>
                            <h2 id="registered-pages-heading">Halaman Terdaftar ({{ count($registeredPages) }} halaman)</h2>
                            @if ($isPublicDataset)
                                <p>Scan Publik Terpadu: maks 2 GET per halaman (indikasi judol &amp; ketersediaan akses) dan 1 koneksi SSL/TLS per host · tanpa discovery &amp; tanpa redirect.</p>
                            @else
                                <p>Hanya path eksplisit pada host <code>{{ $target->host }}</code> (mode fixture lokal).</p>
                            @endif
                        </div>
                        @if ($isPublicDataset)
                            <span class="td-pill is-none">{{ $idlePageCount }} siap · {{ $activePageCount }} antre</span>
                        @endif
                    </div>

                    @if ($isPublicDataset)
                        @if (! $target->is_active)
                            <p class="mb-3 rounded border border-amber-500/40 bg-amber-500/10 p-2.5 text-sm">Aktifkan target terlebih dahulu sebelum menjalankan scan publik.</p>
                        @elseif (! $targetInPublicScope)
                            <p class="mb-3 rounded border border-red-500/40 bg-red-500/10 p-2.5 text-sm text-red-700 dark:text-red-300">
                                Host <code>{{ $target->host }}</code> berada di luar cakupan domain publik yang disetujui sehingga scan publik diblokir.
                            </p>
                        @elseif ($publicPreSessionIssues !== [])
                            <p class="mb-3 rounded border border-red-500/40 bg-red-500/10 p-2.5 text-sm text-red-700 dark:text-red-300">{{ $publicPreSessionIssues[0] }}</p>
                        @elseif ($idlePageCount === 0)
                            <p class="mb-3 rounded border border-sky-500/40 bg-sky-500/10 p-2.5 text-sm">Semua {{ count($registeredPages) }} halaman terdaftar sedang antre atau berjalan. Muat ulang untuk memantau progres.</p>
                        @endif
                    @endif

                    <ul class="td-page-list">
                        @foreach ($registeredPages as $page)
                            @php
                                $pageScan = $page['latest_scan'];
                                $avail = $page['latest_availability'];
                            @endphp
                            <li class="td-page-row">
                                <div class="td-page-info">
                                    <div class="flex flex-wrap items-center gap-2">
                                        <span class="rounded bg-zinc-500/15 px-2 py-0.5 text-xs font-medium">
                                            {{ $page['is_primary'] ? 'Halaman utama' : 'Halaman tambahan' }}
                                        </span>
                                        @if (! $page['is_primary'] && $page['label'])
                                            <strong class="text-sm">{{ $page['label'] }}</strong>
                                        @endif
                                    </div>

                                    <p class="td-page-url m-0">
                                        @if ($isPublicDataset)
                                            <span class="font-sans text-xs font-normal text-zinc-500 dark:text-zinc-400">Akan diperiksa:</span>
                                            {{ $page['url'] }}
                                        @else
                                            {{ $page['url'] }}
                                        @endif
                                    </p>

                                    <div class="td-page-badges">
                                        @if ($pageScan)
                                            <span>Scan #{{ $pageScan->id }}: <strong>{{ $pageScan->status }}</strong></span>
                                            <span>·</span>
                                            <a class="underline font-medium" href="{{ route('scans.show', $pageScan) }}">Lihat bukti &amp; hasil →</a>
                                        @else
                                            <span class="text-zinc-500 dark:text-zinc-400">Belum ada scan untuk halaman ini.</span>
                                        @endif

                                        @if ($avail)
                                            <span>·</span>
                                            <span class="td-pill is-{{ $availPillState($avail->classification, $avail->status) }}">
                                                Akses: {{ in_array($avail->status, ['queued', 'running'], true) ? $statusIdLabel($avail->status) : $avail->classificationLabel() }}
                                                @if ($avail->http_status !== null)
                                                    (HTTP {{ $avail->http_status }})
                                                @endif
                                            </span>
                                        @endif
                                    </div>

                                    @if ($avail && $avail->reason)
                                        <p class="m-0 text-xs text-zinc-500 dark:text-zinc-400">{{ $avail->reason }}</p>
                                    @endif
                                </div>

                                <div class="td-page-actions">
                                    @if ($page['availability_needs_report'])
                                        @if ($page['availability_wa_url'])
                                            <a href="{{ $page['availability_wa_url'] }}" target="_blank" rel="noopener noreferrer" class="wa-btn" title="Laporkan gangguan akses ke {{ $waDivisions['availability'] }} via WhatsApp">
                                                Lapor WA Akses →
                                            </a>
                                        @else
                                            <a href="{{ route('contacts.edit') }}" class="rounded border border-emerald-600/50 px-2.5 py-1.5 text-xs font-medium text-emerald-700 dark:text-emerald-300">
                                                Atur WA Akses
                                            </a>
                                        @endif
                                    @endif

                                    @if ($healthGateDenialReason === null)
                                        @if ($page['has_active_availability'])
                                            <span class="td-pill is-sky">Cek akses antre</span>
                                        @else
                                            <form method="POST" action="{{ route('targets.checks.availability', $target) }}"
                                                  onsubmit="const b=this.querySelector('button[type=submit]'); if(b){b.disabled=true; b.textContent='Mengantrekan...';}">
                                                @csrf
                                                <input type="hidden" name="path" value="{{ $page['path'] }}">
                                                <button type="submit" class="rounded border border-zinc-400 px-2.5 py-1.5 text-xs font-medium">Cek ketersediaan</button>
                                            </form>
                                        @endif
                                    @endif

                                    @if ($isPublicDataset && $target->is_active && $targetInPublicScope && $publicPreSessionIssues === [])
                                        @if ($page['has_active_scan'])
                                            <span class="td-pill is-sky">Sedang antre / berjalan</span>
                                        @elseif ($activePublicSession)
                                            <form method="POST" action="{{ route('targets.scans.public', $target) }}"
                                                  onsubmit="const b=this.querySelector('button[type=submit]'); if(b){b.disabled=true; b.textContent='Mengantrekan...';}">
                                                @csrf
                                                <input type="hidden" name="path" value="{{ $page['path'] }}">
                                                <button type="submit" class="rounded border border-zinc-400 px-3 py-1.5 text-xs font-semibold">Scan halaman ini</button>
                                            </form>
                                        @else
                                            <button type="button"
                                                    class="rounded border border-zinc-400 px-3 py-1.5 text-xs font-semibold focus:outline-none focus:ring-2 focus:ring-lime-400"
                                                    data-open-scan-dialog
                                                    data-scan-action="{{ route('targets.scans.public', $target) }}"
                                                    data-scan-mode="single"
                                                    data-scan-path="{{ $page['path'] }}"
                                                    data-scan-summary="Scan halaman ini: {{ $page['url'] }}"
                                                    data-scan-budget="Maks 2 GET untuk {{ $page['url'] }} (indikasi judol/SEO spam &amp; ketersediaan akses) + 1 koneksi SSL/TLS port 443 untuk host {{ $target->host }}.">
                                                Scan halaman ini
                                            </button>
                                        @endif
                                    @endif

                                    @if (! $page['is_primary'] && $page['id'] !== null)
                                        <form method="POST" action="{{ route('targets.pages.destroy', [$target, $page['id']]) }}">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="rounded border border-red-500/50 px-2.5 py-1.5 text-xs text-red-700 dark:text-red-300">Hapus</button>
                                        </form>
                                    @endif
                                </div>
                            </li>
                        @endforeach
                    </ul>

                    <details class="td-details" @if ($errors->has('page_path') || old('path')) open @endif>
                        <summary>+ Tambah halaman publik pada {{ $target->host }}</summary>
                        <form method="POST" action="{{ route('targets.pages.store', $target) }}" class="td-form-row">
                            @csrf
                            <div>
                                <label for="new-page-path" class="block text-xs font-medium">Path atau URL HTTPS pada host ini</label>
                                <input id="new-page-path" name="path" value="{{ old('path') }}" required maxlength="512" autocomplete="off"
                                       placeholder="/layanan atau https://{{ $target->host }}/layanan"
                                       class="mt-1 w-full rounded border border-zinc-400 bg-transparent p-2 text-sm">
                            </div>
                            <div>
                                <label for="new-page-label" class="block text-xs font-medium">Label halaman (opsional)</label>
                                <input id="new-page-label" name="label" value="{{ old('label') }}" maxlength="255" autocomplete="off"
                                       placeholder="Mis. Halaman Layanan"
                                       class="mt-1 w-full rounded border border-zinc-400 bg-transparent p-2 text-sm">
                            </div>
                            <button type="submit" class="rounded border border-zinc-400 px-3 py-2 text-sm font-medium">Tambah halaman</button>
                        </form>
                    </details>
                </section>

                @if (! $isPublicDataset)
                    <section class="td-panel" aria-labelledby="fixture-scan-heading">
                        <div class="td-panel-head">
                            <div>
                                <h2 id="fixture-scan-heading">Pemeriksaan fixture sintetis</h2>
                                <p>Memeriksa endpoint loopback yang dikonfigurasi, bukan host {{ $target->host }} dan bukan situs publik.</p>
                            </div>
                            @if ($target->is_active)
                                <form method="POST" action="{{ route('targets.scans.fixture', $target) }}">
                                    @csrf
                                    <button type="submit" class="rounded border border-zinc-400 px-4 py-2 text-sm font-medium">Antrekan scan fixture</button>
                                </form>
                            @endif
                        </div>
                        @if ($latestScan)
                            <p class="m-0 text-sm">Scan terakhir #{{ $latestScan->id }}: <strong>{{ $latestScan->status }}</strong></p>
                        @else
                            <p class="m-0 text-sm text-zinc-600 dark:text-zinc-300">Belum ada scan untuk target ini.</p>
                        @endif
                        @if (! $target->is_active)
                            <p class="mt-2 text-xs text-zinc-600 dark:text-zinc-300">Aktifkan target sebelum menjadwalkan scan fixture.</p>
                        @endif
                    </section>
                @endif

                {{-- Card 2: Health Monitoring — B04 TLS + Collapsible B03/B04 History --}}
                <section class="td-panel" aria-labelledby="health-modules-heading">
                    <div class="td-panel-head">
                        <div>
                            <h2 id="health-modules-heading">Sertifikat SSL/TLS &amp; Ketersediaan Akses</h2>
                            <p>Disimpan di riwayat terpisah dari temuan indikasi judol/SEO spam. Ambang peringatan TLS: &le; {{ $certificateWarningThresholdDays }} hari.</p>
                        </div>

                        @if ($healthGateDenialReason === null)
                            @if ($hasActiveCertificateCheck)
                                <span class="td-pill is-sky">TLS sedang antre</span>
                            @else
                                <form method="POST" action="{{ route('targets.checks.certificate', $target) }}"
                                      onsubmit="const b=this.querySelector('button[type=submit]'); if(b){b.disabled=true; b.textContent='Mengantrekan...';}">
                                    @csrf
                                    <button type="submit" class="rounded border border-zinc-400 px-3 py-1.5 text-xs font-medium">Cek sertifikat TLS</button>
                                </form>
                            @endif
                        @endif
                    </div>

                    @if ($healthGateDenialReason !== null)
                        <div role="note" class="mb-3 rounded border border-amber-500/50 bg-amber-500/10 p-3 text-xs text-amber-900 dark:text-amber-200">
                            {{ $healthGateDenialReason }}
                        </div>
                    @endif

                    @if ($latestAvailabilityCheck && $latestAvailabilityCheck->threshold_reached && $latestAvailabilityCheck->in_app_notice)
                        <div role="alert" class="mb-3 rounded border border-red-500/60 bg-red-500/10 p-3 text-sm text-red-800 dark:text-red-200">
                            <p class="m-0 font-semibold">Pemberitahuan Ketersediaan Akses — Ambang Konfirmasi Tercapai</p>
                            <p class="mt-1 mb-0">{{ $latestAvailabilityCheck->in_app_notice }}</p>
                        </div>
                    @endif

                    @if ($latestCertificateCheck)
                        <div class="flex flex-wrap items-center gap-2 text-xs">
                            <span class="td-pill is-{{ $certPillState($latestCertificateCheck->classification, $latestCertificateCheck->status) }}">
                                {{ in_array($latestCertificateCheck->status, ['queued', 'running'], true) ? $statusIdLabel($latestCertificateCheck->status) : $latestCertificateCheck->classificationLabel() }}
                            </span>
                            <span class="text-zinc-600 dark:text-zinc-300">
                                Host: <code>{{ $latestCertificateCheck->host_snapshot }}</code>
                                @if ($latestCertificateCheck->checked_at)
                                    · {{ $latestCertificateCheck->checked_at->timezone('Asia/Jakarta')->format('d M Y H:i') }} WIB
                                @endif
                            </span>
                        </div>

                        <dl class="td-tls-grid">
                            <div class="td-tls-cell">
                                <dt>Masa berlaku</dt>
                                <dd>
                                    @if ($latestCertificateCheck->valid_from && $latestCertificateCheck->valid_to)
                                        {{ $latestCertificateCheck->valid_from->timezone('Asia/Jakarta')->format('d M Y') }}
                                        &ndash;
                                        {{ $latestCertificateCheck->valid_to->timezone('Asia/Jakarta')->format('d M Y') }}
                                    @else
                                        Tidak tersedia
                                    @endif
                                </dd>
                            </div>
                            <div class="td-tls-cell">
                                <dt>Sisa waktu</dt>
                                <dd>{{ $latestCertificateCheck->days_remaining !== null ? $latestCertificateCheck->days_remaining.' hari' : '-' }}</dd>
                            </div>
                            <div class="td-tls-cell">
                                <dt>Hostname &amp; Chain</dt>
                                <dd>
                                    {{ $latestCertificateCheck->hostname_matches === true ? 'Cocok' : ($latestCertificateCheck->hostname_matches === false ? 'Tidak cocok' : 'Belum pasti') }}
                                    ·
                                    {{ $latestCertificateCheck->chain_valid === true ? 'Terverifikasi' : ($latestCertificateCheck->chain_valid === false ? 'Tidak valid' : 'Belum pasti') }}
                                </dd>
                            </div>
                            <div class="td-tls-cell">
                                <dt>Issuer / Subject</dt>
                                <dd class="font-mono text-xs">{{ $latestCertificateCheck->issuer_cn ?: ($latestCertificateCheck->subject_cn ?: '-') }}</dd>
                            </div>
                        </dl>

                        @if ($latestCertificateCheck->reason)
                            <p class="mt-2 mb-0 text-xs text-zinc-600 dark:text-zinc-300">{{ $latestCertificateCheck->reason }}</p>
                        @endif

                        @if ($certNeedsReport)
                            <div class="mt-3">
                                @if ($certWaUrl)
                                    <a href="{{ $certWaUrl }}" target="_blank" rel="noopener noreferrer" class="wa-btn" title="Laporkan sertifikat SSL ke {{ $waDivisions['certificate'] }} via WhatsApp">
                                        Laporkan SSL ke {{ $waDivisions['certificate'] }} via WA →
                                    </a>
                                @else
                                    <a href="{{ route('contacts.edit') }}" class="inline-flex items-center rounded border border-emerald-600/50 px-3 py-1.5 text-xs font-medium text-emerald-700 dark:text-emerald-300">
                                        Atur nomor WA {{ $waDivisions['certificate'] }}
                                    </a>
                                @endif
                            </div>
                        @endif
                    @else
                        <p class="m-0 text-xs text-zinc-600 dark:text-zinc-300">Belum ada pemeriksaan sertifikat TLS untuk hostname <code>{{ $target->host }}</code>.</p>
                    @endif

                    <details class="td-details">
                        <summary>Riwayat ketersediaan akses ({{ $availabilityHistory->count() }}) &amp; sertifikat SSL/TLS ({{ $certificateHistory->count() }})</summary>
                        <div class="mt-3 space-y-4">
                            <div>
                                <p class="mb-1.5 text-xs font-semibold uppercase tracking-wide text-zinc-500 dark:text-zinc-400">Riwayat Ketersediaan Akses</p>
                                @if ($availabilityHistory->isNotEmpty())
                                    <div class="overflow-x-auto">
                                        <table class="w-full border-collapse text-left text-xs">
                                            <thead>
                                                <tr class="border-b border-zinc-300/70 text-zinc-500 dark:border-zinc-700 dark:text-zinc-400">
                                                    <th class="py-1.5 pr-3">Waktu</th>
                                                    <th class="py-1.5 pr-3">URL Exact</th>
                                                    <th class="py-1.5 pr-3">Klasifikasi</th>
                                                    <th class="py-1.5 pr-3">HTTP / Percobaan</th>
                                                    <th class="py-1.5">Catatan</th>
                                                </tr>
                                            </thead>
                                            <tbody class="divide-y divide-zinc-300/40 dark:divide-zinc-800">
                                                @foreach ($availabilityHistory as $item)
                                                    <tr>
                                                        <td class="whitespace-nowrap py-2 pr-3">{{ ($item->finished_at ?? $item->created_at)?->timezone('Asia/Jakarta')->format('d/m/Y H:i') }} WIB</td>
                                                        <td class="break-all py-2 pr-3 font-mono">{{ $item->target_url }}</td>
                                                        <td class="whitespace-nowrap py-2 pr-3">
                                                            <span class="td-pill is-{{ $availPillState($item->classification, $item->status) }}">
                                                                {{ in_array($item->status, ['queued', 'running'], true) ? $statusIdLabel($item->status) : $item->classificationLabel() }}
                                                            </span>
                                                        </td>
                                                        <td class="whitespace-nowrap py-2 pr-3">
                                                            {{ $item->http_status !== null ? 'HTTP '.$item->http_status : ($item->error_type ?: '-') }} · {{ $item->attempt_count }}/{{ $item->max_attempts }}x
                                                        </td>
                                                        <td class="py-2 text-zinc-600 dark:text-zinc-300">{{ $item->reason ?: $statusIdLabel($item->status) }}</td>
                                                    </tr>
                                                @endforeach
                                            </tbody>
                                        </table>
                                    </div>
                                @else
                                    <p class="m-0 text-xs text-zinc-500 dark:text-zinc-400">Belum ada riwayat ketersediaan tersimpan.</p>
                                @endif
                            </div>

                            <div>
                                <p class="mb-1.5 text-xs font-semibold uppercase tracking-wide text-zinc-500 dark:text-zinc-400">Riwayat Sertifikat SSL/TLS</p>
                                @if ($certificateHistory->isNotEmpty())
                                    <div class="overflow-x-auto">
                                        <table class="w-full border-collapse text-left text-xs">
                                            <thead>
                                                <tr class="border-b border-zinc-300/70 text-zinc-500 dark:border-zinc-700 dark:text-zinc-400">
                                                    <th class="py-1.5 pr-3">Waktu</th>
                                                    <th class="py-1.5 pr-3">Klasifikasi</th>
                                                    <th class="py-1.5 pr-3">Sisa hari</th>
                                                    <th class="py-1.5 pr-3">Host / Chain</th>
                                                    <th class="py-1.5">Catatan</th>
                                                </tr>
                                            </thead>
                                            <tbody class="divide-y divide-zinc-300/40 dark:divide-zinc-800">
                                                @foreach ($certificateHistory as $cert)
                                                    <tr>
                                                        <td class="whitespace-nowrap py-2 pr-3">{{ ($cert->checked_at ?? $cert->created_at)?->timezone('Asia/Jakarta')->format('d/m/Y H:i') }} WIB</td>
                                                        <td class="whitespace-nowrap py-2 pr-3">
                                                            <span class="td-pill is-{{ $certPillState($cert->classification, $cert->status) }}">
                                                                {{ in_array($cert->status, ['queued', 'running'], true) ? $statusIdLabel($cert->status) : $cert->classificationLabel() }}
                                                            </span>
                                                        </td>
                                                        <td class="whitespace-nowrap py-2 pr-3">{{ $cert->days_remaining !== null ? $cert->days_remaining.' hari' : '-' }}</td>
                                                        <td class="whitespace-nowrap py-2 pr-3">
                                                            {{ $cert->hostname_matches === true ? 'Cocok' : ($cert->hostname_matches === false ? 'Mismatch' : '?') }}
                                                            /
                                                            {{ $cert->chain_valid === true ? 'Valid' : ($cert->chain_valid === false ? 'Gagal' : '?') }}
                                                        </td>
                                                        <td class="py-2 text-zinc-600 dark:text-zinc-300">{{ $cert->reason ?: $statusIdLabel($cert->status) }}</td>
                                                    </tr>
                                                @endforeach
                                            </tbody>
                                        </table>
                                    </div>
                                @else
                                    <p class="m-0 text-xs text-zinc-500 dark:text-zinc-400">Belum ada riwayat sertifikat TLS tersimpan.</p>
                                @endif
                            </div>
                        </div>
                    </details>
                </section>
            </div>
        </div>
    </div>

    @if ($isPublicDataset && $target->is_active && $targetInPublicScope && $publicPreSessionIssues === [] && ! $activePublicSession)
        <dialog id="public-scan-session-dialog"
                class="m-auto w-full max-w-lg rounded-lg border border-zinc-400 bg-white p-5 text-zinc-900 shadow-xl backdrop:bg-black/60 dark:border-zinc-700 dark:bg-zinc-900 dark:text-zinc-100"
                aria-labelledby="scan-dialog-title">
            <form id="public-scan-session-dialog-form" method="POST" action="{{ route('targets.scans.public', $target) }}" class="space-y-4"
                  onsubmit="const b=this.querySelector('button[type=submit]'); if(b){b.disabled=true; b.textContent='Mengaktifkan sesi & mengantrekan...';}">
                @csrf
                <input type="hidden" name="activate_session" value="1">
                <input type="hidden" name="path" id="scan-dialog-path" value="">

                <div class="space-y-1">
                    <h2 id="scan-dialog-title" class="text-lg font-semibold">Aktifkan Sesi Manual &amp; Lanjutkan Scan Terpadu</h2>
                    <p id="scan-dialog-summary" class="text-sm font-medium"></p>
                    <p id="scan-dialog-budget" class="text-xs text-zinc-600 dark:text-zinc-300"></p>
                </div>

                <div>
                    <label for="scan-dialog-duration" class="block text-sm font-medium">Durasi sesi manual terbatas</label>
                    <select id="scan-dialog-duration" name="duration_minutes" class="mt-1 w-full rounded border border-zinc-400 bg-transparent px-3 py-2 text-sm">
                        @foreach ([30, 60, 120] as $minutes)
                            @if ($minutes <= $publicMaxSessionMinutes)
                                <option value="{{ $minutes }}" @selected((int) old('duration_minutes', min(60, $publicMaxSessionMinutes)) === $minutes)>{{ $minutes }} menit</option>
                            @endif
                        @endforeach
                        @if ($publicMaxSessionMinutes < 30)
                            <option value="{{ $publicMaxSessionMinutes }}" selected>{{ $publicMaxSessionMinutes }} menit</option>
                        @endif
                    </select>
                </div>

                <label class="flex items-start gap-2 text-xs leading-relaxed">
                    <input type="checkbox" id="scan-dialog-risk" name="risk_accepted" value="1" required class="mt-0.5">
                    <span>
                        Saya memahami <strong>T05-publik (isolasi egress OS penuh) tetap BLOCKED</strong> dan menyetujui Scan Terpadu (indikasi judol/SEO spam + ketersediaan akses maks 2 GET per halaman + 1 koneksi SSL/TLS port 443 sekali per hostname, tanpa discovery, tanpa redirect, jeda &ge; 2 detik) hanya pada halaman exact terdaftar di cakupan domain resmi. Sesi manual ini terpisah dari Jadwal Otomatis.
                    </span>
                </label>

                <div class="flex flex-wrap items-center justify-end gap-2 border-t border-zinc-300/60 pt-3 dark:border-zinc-700">
                    <button type="button" id="scan-dialog-cancel" class="rounded border border-zinc-400 px-3 py-1.5 text-sm">Batal</button>
                    <button type="submit" class="rounded border border-emerald-600 bg-emerald-600 px-4 py-1.5 text-sm font-medium text-white">
                        Aktifkan Sesi &amp; Lanjutkan Scan
                    </button>
                </div>
            </form>
        </dialog>

        <script>
            (function () {
                const dialog = document.getElementById('public-scan-session-dialog');
                const form = document.getElementById('public-scan-session-dialog-form');
                const pathInput = document.getElementById('scan-dialog-path');
                const summaryEl = document.getElementById('scan-dialog-summary');
                const budgetEl = document.getElementById('scan-dialog-budget');
                const riskInput = document.getElementById('scan-dialog-risk');
                const cancelBtn = document.getElementById('scan-dialog-cancel');
                if (!dialog || !form || !pathInput || !summaryEl || !budgetEl) return;

                document.querySelectorAll('[data-open-scan-dialog]').forEach((btn) => {
                    btn.addEventListener('click', () => {
                        form.action = btn.getAttribute('data-scan-action') || form.action;
                        const mode = btn.getAttribute('data-scan-mode') || 'single';
                        const pathVal = btn.getAttribute('data-scan-path') || '';
                        pathInput.value = pathVal;
                        pathInput.disabled = mode === 'all';
                        summaryEl.textContent = btn.getAttribute('data-scan-summary') || '';
                        budgetEl.textContent = btn.getAttribute('data-scan-budget') || '';
                        if (riskInput) riskInput.checked = false;
                        if (typeof dialog.showModal === 'function') {
                            dialog.showModal();
                        } else {
                            dialog.setAttribute('open', 'open');
                        }
                    });
                });

                if (cancelBtn) {
                    cancelBtn.addEventListener('click', () => {
                        if (typeof dialog.close === 'function') {
                            dialog.close();
                        } else {
                            dialog.removeAttribute('open');
                        }
                    });
                }
            })();
        </script>
    @endif
</x-layouts::app>
