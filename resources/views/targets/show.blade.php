<x-layouts::app title="Detail target">
    <div class="max-w-4xl space-y-6 p-4">
        <div class="space-y-1">
            <h1 class="text-2xl font-semibold">{{ $target->displayName() }}</h1>
            @if ($target->displayName() !== $target->host)
                <p class="font-mono text-sm text-zinc-600 dark:text-zinc-300">{{ $target->host }}</p>
            @endif
        </div>
        @if (session('status')) <p role="status">{{ session('status') }}</p> @endif
        <p>Aktivasi adalah status administrasi, bukan izin melakukan crawl. Pemeriksaan memerlukan persetujuan dan kebijakan jaringan terpisah. Jika <a class="underline" href="{{ route('public-schedule.show') }}">Jadwal Otomatis</a> sedang aktif, target yang berstatus <strong>aktif</strong> beserta seluruh halaman exact terdaftarnya akan otomatis diikutsertakan pada siklus harian berikutnya.</p>
        @error('scope_notes') <p role="alert">{{ $message }} <a class="underline" href="{{ route('targets.edit', $target) }}">Edit catatan scope</a></p> @enderror
        @error('version') <p role="alert">{{ $message }}</p> @enderror
        @error('path') <p role="alert">{{ $message }}</p> @enderror
        @error('page_path') <p role="alert">{{ $message }}</p> @enderror
        @error('scan') <p role="alert" class="rounded border border-red-500/50 bg-red-500/10 p-3 text-sm text-red-700 dark:text-red-300">{{ $message }}</p> @enderror
        @error('availability') <p role="alert" class="rounded border border-red-500/50 bg-red-500/10 p-3 text-sm text-red-700 dark:text-red-300">{{ $message }}</p> @enderror
        @error('certificate') <p role="alert" class="rounded border border-red-500/50 bg-red-500/10 p-3 text-sm text-red-700 dark:text-red-300">{{ $message }}</p> @enderror
        <dl class="space-y-4">
            <div><dt>Status target</dt><dd><x-target-state :active="$target->is_active" /></dd></div>
            <div><dt>Host</dt><dd><code>{{ $target->host }}</code></dd></div>
            <div><dt>Halaman utama</dt><dd><code>{{ $target->entryUrl() }}</code> <span class="text-sm text-zinc-600 dark:text-zinc-300">(path: <code>{{ $target->normalizedPath() }}</code>)</span></dd></div>
            <div><dt>Nama</dt><dd>{{ $target->label ?: '-' }}</dd></div>
            @php $categoryMeta = $target->serviceCategoryMeta(); @endphp
            <div>
                <dt>Kategori layanan</dt>
                <dd class="flex items-center gap-2">
                    <span class="inline-block h-2.5 w-2.5 rounded-sm" style="background: {{ $categoryMeta['color'] }}" aria-hidden="true"></span>
                    <span>{{ $categoryMeta['label'] }}</span>
                </dd>
            </div>
            <div><dt>Catatan scope dan persetujuan</dt><dd class="whitespace-pre-wrap">{{ $target->scope_notes ?: '-' }}</dd></div>
        </dl>

        @if ($redirectSuggestion)
            <section class="space-y-2 rounded border border-sky-500/60 bg-sky-50/60 p-4 dark:border-sky-400/40 dark:bg-sky-950/20" aria-labelledby="redirect-suggestion-heading">
                <h2 id="redirect-suggestion-heading" class="font-semibold">Saran Halaman Utama dari Redirect Tersimpan</h2>
                <p class="text-sm">
                    Scan #{{ $redirectSuggestion['scan_id'] }} mencatat redirect HTTP {{ $redirectSuggestion['status'] }} ke alamat HTTPS pada host yang sama:
                    <strong><code>{{ $redirectSuggestion['url'] }}</code></strong>
                </p>
                <p class="text-xs text-zinc-700 dark:text-zinc-300">
                    Klik tombol di bawah hanya mengubah path target menjadi <code>{{ $redirectSuggestion['path'] }}</code>; tidak otomatis mengikuti redirect atau menjalankan scan ulang.
                </p>
                <form method="POST" action="{{ route('targets.apply-redirect-path', $target) }}">
                    @csrf
                    <input type="hidden" name="version" value="{{ $target->version }}">
                    <input type="hidden" name="scan_id" value="{{ $redirectSuggestion['scan_id'] }}">
                    <button type="submit" class="rounded border border-sky-600 px-3 py-1.5 text-sm font-medium">Gunakan alamat ini</button>
                </form>
            </section>
        @endif

        @if ($isPublicDataset)
            @include('targets.partials.public-session-panel')
        @endif

        <section class="space-y-4 rounded border border-zinc-300 p-4 dark:border-zinc-700" aria-labelledby="registered-pages-heading">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div>
                    <h2 id="registered-pages-heading" class="font-semibold">
                        Halaman terdaftar pada target ini ({{ count($registeredPages) }} halaman)
                    </h2>
                    <p class="text-sm text-zinc-600 dark:text-zinc-300">
                        Hanya halaman dengan path eksplisit pada host <code>{{ $target->host }}</code> yang dapat diperiksa (tanpa auto-discovery dan tanpa auto-redirect).
                    </p>
                </div>
            </div>

            @if ($isPublicDataset)
                <div class="space-y-2 rounded border border-zinc-300/80 p-3 dark:border-zinc-700">
                    <p class="text-sm">
                        <strong>Scan Publik Terpadu</strong> — {{ count($registeredPages) }} halaman terdaftar
                        ({{ $idlePageCount }} siap diantrekan, {{ $activePageCount }} sedang berjalan/antre).
                    </p>
                    <p class="text-xs text-zinc-600 dark:text-zinc-300">
                        Cakupan request sebelum klik: setiap halaman memakai <strong>maks 2 GET</strong> HTTPS (indikasi judol/SEO spam + pemakaian ulang bukti HTTP scan untuk B03; konfirmasi B03 ke-2 hanya bila percobaan #1 gagal koneksi/DNS/timeout) ditambah <strong>1 koneksi TLS port 443</strong> sekali per hostname <code>{{ $target->host }}</code> untuk B04 (tanpa redirect, jeda &ge; 2 detik, validasi DNS/IP/TLS sebelum setiap koneksi).
                    </p>
                    @if (! $target->is_active)
                        <p class="text-sm">Aktifkan target terlebih dahulu sebelum menjalankan scan publik.</p>
                    @elseif (! $targetInPublicScope)
                        <p class="text-sm text-red-700 dark:text-red-300">
                            Host <code>{{ $target->host }}</code> berada di luar cakupan domain publik yang disetujui sehingga scan publik diblokir.
                        </p>
                    @elseif ($publicPreSessionIssues !== [])
                        <p class="text-sm text-red-700 dark:text-red-300">{{ $publicPreSessionIssues[0] }}</p>
                    @elseif ($idlePageCount === 0)
                        <p class="text-sm">Semua {{ count($registeredPages) }} halaman terdaftar sedang antre atau berjalan. Muat ulang halaman untuk memantau progres.</p>
                    @elseif ($activePublicSession)
                        <form method="POST" action="{{ route('targets.scans.public-all', $target) }}"
                              onsubmit="if(!confirm('Antrekan scan terpadu untuk {{ $idlePageCount }} halaman terdaftar pada {{ $target->host }}? (Maks 2 GET per halaman untuk judol+B03 dan 1 koneksi TLS B04 sekali untuk host {{ $target->host }})')){return false;} const b=this.querySelector('button[type=submit]'); if(b){b.disabled=true; b.textContent='Mengantrekan semua halaman...';}">
                            @csrf
                            <button type="submit" class="rounded border border-zinc-400 px-4 py-2 text-sm font-medium">
                                Scan semua halaman terdaftar ({{ $idlePageCount }} halaman)
                            </button>
                        </form>
                    @else
                        <button type="button"
                                class="rounded border border-zinc-400 px-4 py-2 text-sm font-medium focus:outline-none focus:ring-2 focus:ring-lime-400"
                                data-open-scan-dialog
                                data-scan-action="{{ route('targets.scans.public-all', $target) }}"
                                data-scan-mode="all"
                                data-scan-path=""
                                data-scan-summary="Scan semua halaman terdaftar ({{ $idlePageCount }} halaman pada {{ $target->host }})"
                                data-scan-budget="Maks {{ $idlePageCount * 2 }} GET ({{ $idlePageCount }} halaman × maks 2 GET judol+B03) + 1 koneksi TLS port 443 B04 sekali untuk host {{ $target->host }}.">
                            Scan semua halaman terdaftar ({{ $idlePageCount }} halaman)
                        </button>
                    @endif
                </div>
            @endif

            <ul class="space-y-3">
                @foreach ($registeredPages as $page)
                    @php $pageScan = $page['latest_scan']; @endphp
                    <li class="space-y-2 rounded border border-zinc-300/80 p-3 dark:border-zinc-700">
                        <div class="flex flex-wrap items-start justify-between gap-3">
                            <div class="min-w-0 flex-1 space-y-1">
                                <div class="flex flex-wrap items-center gap-2">
                                    <span class="rounded bg-zinc-500/15 px-2 py-0.5 text-xs font-medium">
                                        {{ $page['is_primary'] ? 'Halaman utama' : 'Halaman tambahan' }}
                                    </span>
                                    @if (! $page['is_primary'] && $page['label'])
                                        <strong class="text-sm">{{ $page['label'] }}</strong>
                                    @endif
                                </div>
                                <p class="break-all text-sm">
                                    @if ($isPublicDataset)
                                        Akan diperiksa: <strong><code>{{ $page['url'] }}</code></strong>
                                        <span class="block text-xs text-zinc-600 dark:text-zinc-400">
                                            Cakupan klik &ldquo;Scan halaman ini&rdquo;: judol/SEO spam + B03 URL ini (maks 2 GET, reuse bukti HTTP) + 1 TLS B04 host <code>{{ $target->host }}</code>.
                                        </span>
                                    @else
                                        URL terdaftar: <strong><code>{{ $page['url'] }}</code></strong>
                                    @endif
                                </p>
                                @if ($pageScan)
                                    <p class="text-sm text-zinc-600 dark:text-zinc-300">
                                        Scan terakhir #{{ $pageScan->id }}: <strong>{{ $pageScan->status }}</strong>
                                        · <a class="underline" href="{{ route('scans.show', $pageScan) }}">Lihat bukti &amp; hasil →</a>
                                    </p>
                                @else
                                    <p class="text-sm text-zinc-600 dark:text-zinc-300">Belum ada scan untuk halaman ini.</p>
                                @endif
                            </div>

                            <div class="flex flex-wrap items-center gap-2">
                                @if ($isPublicDataset && $target->is_active && $targetInPublicScope && $publicPreSessionIssues === [])
                                    @if ($page['has_active_scan'])
                                        <span class="rounded bg-sky-500/15 px-2.5 py-1 text-xs font-medium text-sky-700 dark:text-sky-300">
                                            Sedang antre / berjalan
                                        </span>
                                    @elseif ($activePublicSession)
                                        <form method="POST" action="{{ route('targets.scans.public', $target) }}"
                                              onsubmit="const b=this.querySelector('button[type=submit]'); if(b){b.disabled=true; b.textContent='Mengantrekan...';}">
                                            @csrf
                                            <input type="hidden" name="path" value="{{ $page['path'] }}">
                                            <button type="submit" class="rounded border border-zinc-400 px-3 py-1.5 text-sm font-medium">Scan halaman ini</button>
                                        </form>
                                    @else
                                        <button type="button"
                                                class="rounded border border-zinc-400 px-3 py-1.5 text-sm font-medium focus:outline-none focus:ring-2 focus:ring-lime-400"
                                                data-open-scan-dialog
                                                data-scan-action="{{ route('targets.scans.public', $target) }}"
                                                data-scan-mode="single"
                                                data-scan-path="{{ $page['path'] }}"
                                                data-scan-summary="Scan halaman ini: {{ $page['url'] }}"
                                                data-scan-budget="Maks 2 GET untuk {{ $page['url'] }} (judol/SEO spam + reuse bukti HTTP untuk B03) + 1 koneksi TLS port 443 B04 untuk host {{ $target->host }}.">
                                            Scan halaman ini
                                        </button>
                                    @endif
                                @endif

                                @if (! $page['is_primary'] && $page['id'] !== null)
                                    <form method="POST" action="{{ route('targets.pages.destroy', [$target, $page['id']]) }}">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="rounded border border-red-500/50 px-3 py-1.5 text-xs text-red-700 dark:text-red-300">Hapus</button>
                                    </form>
                                @endif
                            </div>
                        </div>
                    </li>
                @endforeach
            </ul>

            <form method="POST" action="{{ route('targets.pages.store', $target) }}" class="space-y-3 border-t border-zinc-300/60 pt-4 dark:border-zinc-700">
                @csrf
                <h3 class="text-sm font-semibold">+ Tambah halaman publik pada {{ $target->host }}</h3>
                <div class="grid gap-3 sm:grid-cols-2">
                    <div>
                        <label for="new-page-path" class="block text-sm">Path atau URL HTTPS pada host ini</label>
                        <input id="new-page-path" name="path" value="{{ old('path') }}" required maxlength="512" autocomplete="off"
                               placeholder="/layanan atau https://{{ $target->host }}/layanan"
                               class="mt-1 w-full rounded border border-zinc-400 bg-transparent p-2 text-sm">
                    </div>
                    <div>
                        <label for="new-page-label" class="block text-sm">Label halaman (opsional)</label>
                        <input id="new-page-label" name="label" value="{{ old('label') }}" maxlength="255" autocomplete="off"
                               placeholder="Mis. Halaman Layanan / Berita"
                               class="mt-1 w-full rounded border border-zinc-400 bg-transparent p-2 text-sm">
                    </div>
                </div>
                <button type="submit" class="rounded border border-zinc-400 px-3 py-1.5 text-sm font-medium">Tambah halaman</button>
            </form>
        </section>

        @if (! $isPublicDataset)
            <section class="space-y-2 rounded border border-zinc-300 p-4 dark:border-zinc-700" aria-labelledby="fixture-scan-heading">
                <h2 id="fixture-scan-heading" class="font-semibold">Pemeriksaan fixture sintetis</h2>
                <p>Mode ini memeriksa endpoint loopback yang dikonfigurasi, bukan host {{ $target->host }} dan bukan situs publik.</p>
                @if ($latestScan)
                    <p>Scan terakhir #{{ $latestScan->id }}: <strong>{{ $latestScan->status }}</strong></p>
                @else
                    <p>Belum ada scan untuk target ini.</p>
                @endif
                @if ($target->is_active)
                    <form method="POST" action="{{ route('targets.scans.fixture', $target) }}">
                        @csrf
                        <button type="submit" class="rounded border border-zinc-400 px-4 py-2">Antrekan scan fixture</button>
                    </form>
                @else
                    <p>Aktifkan target sebelum menjadwalkan scan fixture.</p>
                @endif
            </section>
        @endif

        @php
            $availabilityBadgeClass = static function (?string $classification, string $status): string {
                if (in_array($status, ['queued', 'running'], true)) {
                    return 'bg-sky-500/15 text-sky-700 dark:text-sky-300';
                }

                return match ($classification) {
                    'responding' => 'bg-emerald-500/15 text-emerald-700 dark:text-emerald-300',
                    'responding_with_error' => 'bg-amber-500/15 text-amber-800 dark:text-amber-300',
                    'unreachable_from_probe' => 'bg-red-500/15 text-red-700 dark:text-red-300',
                    default => 'bg-zinc-500/15 text-zinc-700 dark:text-zinc-300',
                };
            };

            $certificateBadgeClass = static function (?string $classification, string $status): string {
                if (in_array($status, ['queued', 'running'], true)) {
                    return 'bg-sky-500/15 text-sky-700 dark:text-sky-300';
                }

                return match ($classification) {
                    'valid' => 'bg-emerald-500/15 text-emerald-700 dark:text-emerald-300',
                    'expiring_soon' => 'bg-amber-500/15 text-amber-800 dark:text-amber-300',
                    'invalid' => 'bg-red-500/15 text-red-700 dark:text-red-300',
                    default => 'bg-zinc-500/15 text-zinc-700 dark:text-zinc-300',
                };
            };

            $statusIdLabel = static fn (string $status): string => match ($status) {
                'queued' => 'Dalam antrean',
                'running' => 'Sedang berjalan',
                'completed' => 'Selesai',
                'cancelled' => 'Dibatalkan',
                'failed' => 'Gagal',
                default => $status,
            };
        @endphp

        <section class="space-y-5 rounded border border-zinc-300 p-4 dark:border-zinc-700" aria-labelledby="health-modules-heading">
            <div class="space-y-1">
                <h2 id="health-modules-heading" class="text-lg font-semibold">Pemantauan Kesehatan Layanan (Terpisah dari Temuan Judol)</h2>
                <p class="text-sm text-zinc-600 dark:text-zinc-300">
                    Hasil pemeriksaan ketersediaan (B03) dan sertifikat TLS (B04) disimpan di riwayat terpisah, tidak mengubah temuan indikasi judol/SEO spam, dan selalu tunduk pada gate izin publik, antrean, serta jeda permintaan.
                </p>
            </div>

            @if ($healthGateDenialReason !== null)
                <div role="note" class="rounded border border-amber-500/50 bg-amber-500/10 p-3 text-sm text-amber-900 dark:text-amber-200">
                    <strong>Pemeriksaan manual B03/B04 saat ini diblokir:</strong> {{ $healthGateDenialReason }}
                </div>
            @endif

            {{-- B03: Availability Checker --}}
            <div class="space-y-4 rounded border border-zinc-300/80 p-4 dark:border-zinc-700" aria-labelledby="b03-heading">
                <div class="flex flex-wrap items-start justify-between gap-2">
                    <div class="space-y-1">
                        <h3 id="b03-heading" class="font-semibold">Pemeriksaan Ketersediaan (B03)</h3>
                        <p class="text-xs text-zinc-600 dark:text-zinc-300">
                            Memeriksa URL halaman terdaftar secara exact (tanpa redirect otomatis). Konfirmasi ulang terbatas maks {{ $availabilityMaxAttempts }} percobaan hanya pada kegagalan koneksi/DNS/timeout; HTTP 403/429 berhenti sesuai stop policy dan HTTP 5xx dicatat sebagai server merespons dengan error.
                        </p>
                    </div>
                </div>

                @if ($latestAvailabilityCheck && $latestAvailabilityCheck->threshold_reached && $latestAvailabilityCheck->in_app_notice)
                    <div role="alert" class="rounded border border-red-500/60 bg-red-500/10 p-3 text-sm text-red-800 dark:text-red-200">
                        <p class="font-semibold">Pemberitahuan Dalam Aplikasi — Ambang Konfirmasi B03 Tercapai</p>
                        <p class="mt-1">{{ $latestAvailabilityCheck->in_app_notice }}</p>
                    </div>
                @endif

                <div class="space-y-2">
                    <p class="text-xs font-medium uppercase tracking-wide text-zinc-500 dark:text-zinc-400">Status terakhir per halaman terdaftar</p>
                    <ul class="space-y-2">
                        @foreach ($registeredPages as $page)
                            @php $avail = $page['latest_availability']; @endphp
                            <li class="flex flex-wrap items-start justify-between gap-3 rounded border border-zinc-300/70 p-3 text-sm dark:border-zinc-700/80">
                                <div class="min-w-0 flex-1 space-y-1">
                                    <p class="break-all font-mono text-xs sm:text-sm">{{ $page['url'] }}</p>
                                    @if ($avail)
                                        <div class="flex flex-wrap items-center gap-2">
                                            <span class="rounded px-2 py-0.5 text-xs font-medium {{ $availabilityBadgeClass($avail->classification, $avail->status) }}">
                                                @if (in_array($avail->status, ['queued', 'running'], true))
                                                    {{ $statusIdLabel($avail->status) }}
                                                @else
                                                    {{ $avail->classificationLabel() }}
                                                @endif
                                            </span>
                                            <span class="text-xs text-zinc-600 dark:text-zinc-300">
                                                Status proses: {{ $statusIdLabel($avail->status) }}
                                                @if ($avail->http_status !== null)
                                                    · HTTP {{ $avail->http_status }}
                                                @endif
                                                @if ($avail->attempt_count > 0)
                                                    · {{ $avail->attempt_count }}/{{ $avail->max_attempts }} percobaan
                                                @endif
                                                @if ($avail->finished_at)
                                                    · {{ $avail->finished_at->timezone('Asia/Jakarta')->format('d M Y H:i') }} WIB
                                                @endif
                                            </span>
                                        </div>
                                        @if ($avail->reason)
                                            <p class="text-xs text-zinc-600 dark:text-zinc-300">{{ $avail->reason }}</p>
                                        @endif
                                    @else
                                        <p class="text-xs text-zinc-600 dark:text-zinc-300">Belum ada pemeriksaan ketersediaan untuk URL ini.</p>
                                    @endif
                                </div>

                                <div class="flex items-center gap-2">
                                    @if ($healthGateDenialReason === null)
                                        @if ($page['has_active_availability'])
                                            <span class="rounded bg-sky-500/15 px-2.5 py-1 text-xs font-medium text-sky-700 dark:text-sky-300">
                                                Sedang antre / berjalan
                                            </span>
                                        @else
                                            <form method="POST" action="{{ route('targets.checks.availability', $target) }}"
                                                  onsubmit="const b=this.querySelector('button[type=submit]'); if(b){b.disabled=true; b.textContent='Mengantrekan...';}">
                                                @csrf
                                                <input type="hidden" name="path" value="{{ $page['path'] }}">
                                                <button type="submit" class="rounded border border-zinc-400 px-3 py-1.5 text-xs font-medium focus:outline-none focus:ring-2 focus:ring-lime-400">Cek ketersediaan</button>
                                            </form>
                                        @endif
                                    @endif
                                </div>
                            </li>
                        @endforeach
                    </ul>
                </div>

                @if ($availabilityHistory->isNotEmpty())
                    <div class="space-y-2 border-t border-zinc-300/60 pt-3 dark:border-zinc-700">
                        <p class="text-xs font-medium uppercase tracking-wide text-zinc-500 dark:text-zinc-400">Riwayat pemeriksaan ketersediaan ({{ $availabilityHistory->count() }} terbaru)</p>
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
                                            <td class="whitespace-nowrap py-2 pr-3">
                                                {{ ($item->finished_at ?? $item->created_at)?->timezone('Asia/Jakarta')->format('d/m/Y H:i') }} WIB
                                            </td>
                                            <td class="break-all py-2 pr-3 font-mono">{{ $item->target_url }}</td>
                                            <td class="whitespace-nowrap py-2 pr-3">
                                                <span class="rounded px-2 py-0.5 font-medium {{ $availabilityBadgeClass($item->classification, $item->status) }}">
                                                    {{ in_array($item->status, ['queued', 'running'], true) ? $statusIdLabel($item->status) : $item->classificationLabel() }}
                                                </span>
                                            </td>
                                            <td class="whitespace-nowrap py-2 pr-3">
                                                {{ $item->http_status !== null ? 'HTTP '.$item->http_status : ($item->error_type ?: '-') }}
                                                · {{ $item->attempt_count }}/{{ $item->max_attempts }}x
                                            </td>
                                            <td class="py-2 text-zinc-600 dark:text-zinc-300">{{ $item->reason ?: $statusIdLabel($item->status) }}</td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    </div>
                @else
                    <p class="text-xs text-zinc-600 dark:text-zinc-300">Belum ada riwayat pemeriksaan ketersediaan tersimpan.</p>
                @endif
            </div>

            {{-- B04: Certificate / TLS Checker --}}
            <div class="space-y-4 rounded border border-zinc-300/80 p-4 dark:border-zinc-700" aria-labelledby="b04-heading">
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <div class="space-y-1">
                        <h3 id="b04-heading" class="font-semibold">Sertifikat TLS (B04)</h3>
                        <p class="text-xs text-zinc-600 dark:text-zinc-300">
                            Diperiksa satu kali pada level hostname <code>{{ $target->host }}</code> (port 443, verifikasi TLS penuh tanpa fallback tidak aman). Ambang mendekati kedaluwarsa: &le; {{ $certificateWarningThresholdDays }} hari.
                        </p>
                    </div>

                    <div>
                        @if ($healthGateDenialReason === null)
                            @if ($hasActiveCertificateCheck)
                                <span class="rounded bg-sky-500/15 px-2.5 py-1 text-xs font-medium text-sky-700 dark:text-sky-300">
                                    Sedang antre / berjalan
                                </span>
                            @else
                                <form method="POST" action="{{ route('targets.checks.certificate', $target) }}"
                                      onsubmit="const b=this.querySelector('button[type=submit]'); if(b){b.disabled=true; b.textContent='Mengantrekan...';}">
                                    @csrf
                                    <button type="submit" class="rounded border border-zinc-400 px-3 py-1.5 text-xs font-medium focus:outline-none focus:ring-2 focus:ring-lime-400">Cek sertifikat TLS</button>
                                </form>
                            @endif
                        @endif
                    </div>
                </div>

                @if ($latestCertificateCheck)
                    <div class="space-y-2 rounded border border-zinc-300/70 p-3 text-sm dark:border-zinc-700/80">
                        <div class="flex flex-wrap items-center gap-2">
                            <span class="rounded px-2 py-0.5 text-xs font-medium {{ $certificateBadgeClass($latestCertificateCheck->classification, $latestCertificateCheck->status) }}">
                                {{ in_array($latestCertificateCheck->status, ['queued', 'running'], true) ? $statusIdLabel($latestCertificateCheck->status) : $latestCertificateCheck->classificationLabel() }}
                            </span>
                            <span class="text-xs text-zinc-600 dark:text-zinc-300">
                                Host: <code>{{ $latestCertificateCheck->host_snapshot }}</code>
                                · Status proses: {{ $statusIdLabel($latestCertificateCheck->status) }}
                                @if ($latestCertificateCheck->checked_at)
                                    · Diperiksa {{ $latestCertificateCheck->checked_at->timezone('Asia/Jakarta')->format('d M Y H:i') }} WIB
                                @endif
                            </span>
                        </div>

                        <dl class="grid gap-2 text-xs sm:grid-cols-2">
                            <div>
                                <dt class="text-zinc-500 dark:text-zinc-400">Masa berlaku</dt>
                                <dd>
                                    @if ($latestCertificateCheck->valid_from && $latestCertificateCheck->valid_to)
                                        {{ $latestCertificateCheck->valid_from->timezone('Asia/Jakarta')->format('d M Y') }}
                                        &ndash;
                                        {{ $latestCertificateCheck->valid_to->timezone('Asia/Jakarta')->format('d M Y') }}
                                    @else
                                        Tidak tersedia (handshake belum membuktikan metadata)
                                    @endif
                                </dd>
                            </div>
                            <div>
                                <dt class="text-zinc-500 dark:text-zinc-400">Sisa waktu</dt>
                                <dd>
                                    @if ($latestCertificateCheck->days_remaining !== null)
                                        <strong>{{ $latestCertificateCheck->days_remaining }} hari</strong>
                                    @else
                                        -
                                    @endif
                                </dd>
                            </div>
                            <div>
                                <dt class="text-zinc-500 dark:text-zinc-400">Kecocokan hostname</dt>
                                <dd>
                                    @if ($latestCertificateCheck->hostname_matches === true)
                                        Cocok
                                    @elseif ($latestCertificateCheck->hostname_matches === false)
                                        Tidak cocok
                                    @else
                                        Belum dapat dipastikan
                                    @endif
                                </dd>
                            </div>
                            <div>
                                <dt class="text-zinc-500 dark:text-zinc-400">Validasi rantai (chain)</dt>
                                <dd>
                                    @if ($latestCertificateCheck->chain_valid === true)
                                        Terverifikasi
                                    @elseif ($latestCertificateCheck->chain_valid === false)
                                        Tidak valid / tidak tepercaya
                                    @else
                                        Belum dapat dipastikan
                                    @endif
                                </dd>
                            </div>
                            @if ($latestCertificateCheck->issuer_cn || $latestCertificateCheck->subject_cn)
                                <div class="sm:col-span-2">
                                    <dt class="text-zinc-500 dark:text-zinc-400">Subject / Issuer</dt>
                                    <dd class="font-mono">
                                        {{ $latestCertificateCheck->subject_cn ?: '-' }} · Issuer: {{ $latestCertificateCheck->issuer_cn ?: '-' }}
                                    </dd>
                                </div>
                            @endif
                        </dl>

                        @if ($latestCertificateCheck->reason)
                            <p class="text-xs text-zinc-600 dark:text-zinc-300">{{ $latestCertificateCheck->reason }}</p>
                        @endif
                    </div>
                @else
                    <p class="text-xs text-zinc-600 dark:text-zinc-300">Belum ada pemeriksaan sertifikat TLS untuk hostname <code>{{ $target->host }}</code>.</p>
                @endif

                @if ($certificateHistory->count() > 1)
                    <div class="space-y-2 border-t border-zinc-300/60 pt-3 dark:border-zinc-700">
                        <p class="text-xs font-medium uppercase tracking-wide text-zinc-500 dark:text-zinc-400">Riwayat pemeriksaan sertifikat TLS ({{ $certificateHistory->count() }} terbaru)</p>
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
                                            <td class="whitespace-nowrap py-2 pr-3">
                                                {{ ($cert->checked_at ?? $cert->created_at)?->timezone('Asia/Jakarta')->format('d/m/Y H:i') }} WIB
                                            </td>
                                            <td class="whitespace-nowrap py-2 pr-3">
                                                <span class="rounded px-2 py-0.5 font-medium {{ $certificateBadgeClass($cert->classification, $cert->status) }}">
                                                    {{ in_array($cert->status, ['queued', 'running'], true) ? $statusIdLabel($cert->status) : $cert->classificationLabel() }}
                                                </span>
                                            </td>
                                            <td class="whitespace-nowrap py-2 pr-3">
                                                {{ $cert->days_remaining !== null ? $cert->days_remaining.' hari' : '-' }}
                                            </td>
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
                    </div>
                @endif
            </div>
        </section>

        <div class="flex flex-wrap items-center gap-4">
            <a class="underline" href="{{ route('targets.edit', $target) }}">Edit metadata &amp; path</a>
            <a class="underline" href="{{ route('targets.index') }}">Daftar target</a>
            @if ($target->is_active)
                <form method="POST" action="{{ route('targets.destroy', $target) }}">
                    @csrf @method('DELETE')
                    <input type="hidden" name="version" value="{{ $target->version }}">
                    <button type="submit" class="rounded border border-zinc-400 px-4 py-2">Arsipkan / nonaktifkan</button>
                </form>
            @else
                <form method="POST" action="{{ route('targets.activate', $target) }}" class="space-y-1">
                    @csrf
                    <input type="hidden" name="version" value="{{ $target->version }}">
                    <button type="submit" class="rounded border border-zinc-400 px-4 py-2">Aktifkan target</button>
                    <p class="text-xs text-zinc-600 dark:text-zinc-300">Konsekuensi aktivasi: target aktif ini (dan semua halaman terdaftarnya) akan otomatis ikut siklus <a class="underline" href="{{ route('public-schedule.show') }}">Jadwal Otomatis</a> berikutnya bila jadwal aktif.</p>
                </form>
            @endif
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
                        Saya memahami <strong>T05-publik (isolasi egress OS penuh) tetap BLOCKED</strong> dan menyetujui Scan Terpadu (judol/SEO spam + B03 ketersediaan maks 2 GET per halaman + 1 TLS port 443 B04 sekali per hostname, tanpa discovery, tanpa redirect, jeda &ge; 2 detik) hanya pada halaman exact terdaftar di cakupan domain resmi. Sesi manual ini terpisah dari Jadwal Otomatis.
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
