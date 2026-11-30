<x-layouts::app :title="isset($target) ? 'Edit target' : 'Tambah target'">
    <div class="max-w-2xl space-y-6 p-4">
        <h1 class="text-2xl font-semibold">{{ isset($target) ? 'Edit target' : 'Tambah target' }}</h1>
        <form method="POST" action="{{ isset($target) ? route('targets.update', $target) : route('targets.store') }}" class="space-y-4">
            @csrf
            @isset($target) @method('PATCH') @endisset
            @isset($target)
                <input type="hidden" name="version" value="{{ old('version', $target->version) }}">
                @error('version') <p role="alert">{{ $message }} <a class="underline" href="{{ route('targets.edit', $target) }}">Muat ulang</a></p> @enderror
                <p>Host: {{ $target->host }}</p>
                <p>Host tidak dapat diubah. Untuk host lain, tambahkan target baru.</p>
            @else
                <div>
                    <label for="host" class="block">Host</label>
                    <input id="host" name="host" value="{{ old('host') }}" required maxlength="253" class="w-full rounded border border-zinc-400 bg-transparent p-2">
                    <p>Contoh: layanan.example.org. Target baru berstatus nonaktif.</p>
                    @error('host') <p role="alert">{{ $message }}</p> @enderror
                </div>
            @endisset
            <div>
                <label for="label" class="block">Nama (opsional)</label>
                <input id="label" name="label" value="{{ old('label', $target->label ?? '') }}" maxlength="255" class="w-full rounded border border-zinc-400 bg-transparent p-2">
                @error('label') <p role="alert">{{ $message }}</p> @enderror
            </div>
            <div>
                <label for="scope_notes" class="block">Catatan scope dan persetujuan (wajib untuk target aktif)</label>
                <textarea id="scope_notes" name="scope_notes" maxlength="10000" rows="5" class="w-full rounded border border-zinc-400 bg-transparent p-2">{{ old('scope_notes', $target->scope_notes ?? '') }}</textarea>
                @error('scope_notes') <p role="alert">{{ $message }}</p> @enderror
            </div>
            <button type="submit" class="rounded border border-zinc-400 px-4 py-2">Simpan</button>
            <a class="ml-4 underline" href="{{ route('targets.index') }}">Batal</a>
        </form>
    </div>
</x-layouts::app>
