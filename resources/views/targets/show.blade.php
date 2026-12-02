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
            <div><dt>Nama</dt><dd>{{ $target->label ?: '-' }}</dd></div>
            <div><dt>Catatan scope dan persetujuan</dt><dd class="whitespace-pre-wrap">{{ $target->scope_notes ?: '-' }}</dd></div>
        </dl>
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
        <div class="flex flex-wrap items-center gap-4">
            <a class="underline" href="{{ route('targets.edit', $target) }}">Edit metadata</a>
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
