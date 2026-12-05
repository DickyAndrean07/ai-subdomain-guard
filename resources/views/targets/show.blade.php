<x-layouts::app title="Detail target">
    <div class="max-w-4xl space-y-6 p-4">
        <div class="space-y-1">
            <h1 class="text-2xl font-semibold">{{ $target->displayName() }}</h1>
            @if ($target->displayName() !== $target->host)
                <p class="font-mono text-sm text-zinc-600 dark:text-zinc-300">{{ $target->host }}</p>
            @endif
        </div>
        @if (session('status')) <p role="status">{{ session('status') }}</p> @endif
        <p>Aktivasi adalah status administrasi, bukan izin melakukan crawl. Pemeriksaan memerlukan persetujuan dan kebijakan jaringan terpisah.</p>
        @error('scope_notes') <p role="alert">{{ $message }} <a class="underline" href="{{ route('targets.edit', $target) }}">Edit catatan scope</a></p> @enderror
        @error('version') <p role="alert">{{ $message }}</p> @enderror
        @error('path') <p role="alert">{{ $message }}</p> @enderror
        @error('page_path') <p role="alert">{{ $message }}</p> @enderror
        @error('scan') <p role="alert">{{ $message }}</p> @enderror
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
                        <strong>Scan Publik</strong> — {{ count($registeredPages) }} halaman terdaftar
                        ({{ $idlePageCount }} siap diantrekan, {{ $activePageCount }} sedang berjalan/antre).
                        Setiap halaman diantrekan sebagai scan terpisah (maks 2 identitas per halaman, jeda antar request, DNS/IP/TLS divalidasi sebelum setiap request).
                    </p>
                    @if (! $target->is_active)
                        <p class="text-sm">Aktifkan target terlebih dahulu sebelum menjalankan scan publik.</p>
                    @elseif (! $targetInPublicScope)
                        <p class="text-sm text-red-700 dark:text-red-300">
                            Host <code>{{ $target->host }}</code> berada di luar cakupan domain publik yang disetujui sehingga scan publik diblokir.
                        </p>
                    @elseif (! $activePublicSession)
                        <p class="text-sm">Aktifkan Sesi Scan Publik Terbatas di atas terlebih dahulu sebelum menjalankan scan publik.</p>
                    @elseif ($idlePageCount === 0)
                        <p class="text-sm">Semua {{ count($registeredPages) }} halaman terdaftar sedang antre atau berjalan. Muat ulang halaman untuk memantau progres.</p>
                    @else
                        <form method="POST" action="{{ route('targets.scans.public-all', $target) }}"
                              onsubmit="if(!confirm('Antrekan {{ $idlePageCount }} scan publik terpisah untuk {{ $idlePageCount }} halaman terdaftar pada {{ $target->host }}?')){return false;} const b=this.querySelector('button[type=submit]'); if(b){b.disabled=true; b.textContent='Mengantrekan semua halaman...';}">
                            @csrf
                            <button type="submit" class="rounded border border-zinc-400 px-4 py-2 text-sm font-medium">
                                Scan semua halaman terdaftar ({{ $idlePageCount }} halaman)
                            </button>
                        </form>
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
                                @if ($isPublicDataset && $target->is_active && $targetInPublicScope && $activePublicSession)
                                    @if ($page['has_active_scan'])
                                        <span class="rounded bg-sky-500/15 px-2.5 py-1 text-xs font-medium text-sky-700 dark:text-sky-300">
                                            Sedang antre / berjalan
                                        </span>
                                    @else
                                        <form method="POST" action="{{ route('targets.scans.public', $target) }}"
                                              onsubmit="const b=this.querySelector('button[type=submit]'); if(b){b.disabled=true; b.textContent='Mengantrekan...';}">
                                            @csrf
                                            <input type="hidden" name="path" value="{{ $page['path'] }}">
                                            <button type="submit" class="rounded border border-zinc-400 px-3 py-1.5 text-sm font-medium">Scan halaman ini</button>
                                        </form>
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
                <form method="POST" action="{{ route('targets.activate', $target) }}">
                    @csrf
                    <input type="hidden" name="version" value="{{ $target->version }}">
                    <button type="submit" class="rounded border border-zinc-400 px-4 py-2">Aktifkan target</button>
                </form>
            @endif
        </div>
    </div>
</x-layouts::app>
