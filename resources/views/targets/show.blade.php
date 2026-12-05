<x-layouts::app title="Detail target">
    <div class="max-w-2xl space-y-6 p-4">
        <h1 class="text-2xl font-semibold">{{ $target->host }}</h1>
        @if (session('status')) <p role="status">{{ session('status') }}</p> @endif
        <p>Aktivasi adalah status administrasi, bukan izin melakukan crawl. Pemeriksaan memerlukan persetujuan dan kebijakan jaringan terpisah.</p>
        @error('scope_notes') <p role="alert">{{ $message }} <a class="underline" href="{{ route('targets.edit', $target) }}">Edit catatan scope</a></p> @enderror
        @error('version') <p role="alert">{{ $message }}</p> @enderror
        @error('scan') <p role="alert">{{ $message }}</p> @enderror
        <dl class="space-y-4">
            <div><dt>Status target</dt><dd><x-target-state :active="$target->is_active" /></dd></div>
            <div><dt>Halaman utama</dt><dd><code>{{ $target->entryUrl() }}</code> <span class="text-sm text-zinc-600 dark:text-zinc-300">(path: <code>{{ $target->normalizedPath() }}</code>)</span></dd></div>
            <div><dt>Nama</dt><dd>{{ $target->label ?: '-' }}</dd></div>
            <div><dt>Catatan scope dan persetujuan</dt><dd class="whitespace-pre-wrap">{{ $target->scope_notes ?: '-' }}</dd></div>
        </dl>
        @if ($isPublicDataset)
            @include('targets.partials.public-session-panel')
            <section class="space-y-3 rounded border border-zinc-300 p-4 dark:border-zinc-700" aria-labelledby="public-scan-heading">
                <h2 id="public-scan-heading" class="font-semibold">Pemeriksaan Publik Terbatas</h2>
                <p class="text-sm">
                    Akan diperiksa: <strong><code>{{ $target->entryUrl() }}</code></strong>
                </p>
                <p class="text-sm">
                    GET hanya ke URL di atas (maks 2 identitas, redirect nonaktif, tidak mengikuti link lain, validasi DNS/IP publik &amp; TLS pinning, diproses melalui antrean worker).
                </p>
                @if ($latestScan)
                    <p class="text-sm">
                        Scan terakhir #{{ $latestScan->id }}: <strong>{{ $latestScan->status }}</strong>
                        · <a class="underline" href="{{ route('scans.show', $latestScan) }}">Lihat bukti &amp; hasil →</a>
                    </p>
                @else
                    <p class="text-sm">Belum ada scan untuk target ini.</p>
                @endif

                @if (! $target->is_active)
                    <p class="text-sm">Aktifkan target terlebih dahulu sebelum menjalankan Scan Publik.</p>
                @elseif (! $targetInPublicScope)
                    <p class="text-sm text-red-700 dark:text-red-300">
                        Host <code>{{ $target->host }}</code> berada di luar cakupan domain publik yang disetujui sehingga Scan Publik diblokir.
                    </p>
                @elseif (! $activePublicSession)
                    <p class="text-sm">Aktifkan Sesi Scan Publik Terbatas di atas terlebih dahulu sebelum menjalankan Scan Publik.</p>
                @elseif ($hasActiveScan)
                    <p class="text-sm">Scan untuk target ini sedang dalam antrean atau berjalan. Muat ulang halaman untuk memantau status terbaru.</p>
                @else
                    <form method="POST" action="{{ route('targets.scans.public', $target) }}" onsubmit="const b=this.querySelector('button[type=submit]'); if(b){b.disabled=true; b.textContent='Mengantrekan Scan Publik...';}">
                        @csrf
                        <button type="submit" class="rounded border border-zinc-400 px-4 py-2 font-medium">Scan Publik</button>
                    </form>
                @endif
            </section>
        @else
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
