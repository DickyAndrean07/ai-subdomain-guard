<x-layouts::app title="Detail target">
    <div class="max-w-2xl space-y-6 p-4">
        <h1 class="text-2xl font-semibold">{{ $target->host }}</h1>
        @if (session('status')) <p role="status">{{ session('status') }}</p> @endif
        <p>Aktivasi adalah status administrasi, bukan izin melakukan crawl. Pemeriksaan memerlukan persetujuan dan kebijakan jaringan terpisah.</p>
        @error('scope_notes') <p role="alert">{{ $message }} <a class="underline" href="{{ route('targets.edit', $target) }}">Edit catatan scope</a></p> @enderror
        @error('version') <p role="alert">{{ $message }}</p> @enderror
        <dl class="space-y-4">
            <div><dt>Status</dt><dd>{{ $target->is_active ? 'Aktif' : 'Nonaktif' }}</dd></div>
            <div><dt>Nama</dt><dd>{{ $target->label ?: '-' }}</dd></div>
            <div><dt>Catatan scope dan persetujuan</dt><dd class="whitespace-pre-wrap">{{ $target->scope_notes ?: '-' }}</dd></div>
        </dl>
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
