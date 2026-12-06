<x-layouts::app :title="isset($target) ? 'Edit target' : 'Tambah target'">
    <div class="max-w-2xl space-y-6 p-4">
        <h1 class="text-2xl font-semibold">{{ isset($target) ? 'Edit target' : 'Tambah target' }}</h1>
        <form method="POST" action="{{ isset($target) ? route('targets.update', $target) : route('targets.store') }}" class="space-y-4">
            @csrf
            @isset($target) @method('PATCH') @endisset
            @isset($target)
                <input type="hidden" name="version" value="{{ old('version', $target->version) }}">
                @error('version') <p role="alert">{{ $message }} <a class="underline" href="{{ route('targets.edit', $target) }}">Muat ulang</a></p> @enderror
                <p>Host: <strong>{{ $target->host }}</strong></p>
                <p>Host tidak dapat diubah. Untuk host lain, tambahkan target baru.</p>
                <div>
                    <label for="path" class="block">Halaman Utama Target (Path atau URL HTTPS host ini)</label>
                    <input id="path" name="path" value="{{ old('path', $target->normalizedPath()) }}" maxlength="512" autocomplete="off" placeholder="/ atau https://{{ $target->host }}/layanan" class="w-full rounded border border-zinc-400 bg-transparent p-2">
                    <p>Default <code>/</code>. Contoh: <code>/layanan</code> atau tempel <code>https://{{ $target->host }}/layanan</code>. Perubahan path hanya berlaku untuk scan berikutnya dan tidak mengubah riwayat scan lama.</p>
                    @error('path') <p role="alert">{{ $message }}</p> @enderror
                </div>
            @else
                <div>
                    <label for="host" class="block">Target (host atau URL HTTPS lengkap)</label>
                    <input id="host" name="host" value="{{ old('host') }}" required maxlength="512" autocomplete="off" placeholder="mpp.gresikkab.go.id atau https://mpp.gresikkab.go.id/layanan" class="w-full rounded border border-zinc-400 bg-transparent p-2">
                    <p>Contoh: <code>mpp.gresikkab.go.id</code> (otomatis memakai path <code>/</code>) atau <code>https://mpp.gresikkab.go.id/layanan</code>. Hanya HTTPS port 443 tanpa query/fragment. Target baru berstatus nonaktif dan baru ikut <a class="underline" href="{{ route('public-schedule.show') }}">Jadwal Otomatis</a> setelah diaktifkan.</p>
                    @error('host') <p role="alert">{{ $message }}</p> @enderror
                </div>
            @endisset
            <div>
                <label for="label" class="block">Nama (opsional)</label>
                <input id="label" name="label" value="{{ old('label', $target->label ?? '') }}" maxlength="255" class="w-full rounded border border-zinc-400 bg-transparent p-2">
                @error('label') <p role="alert">{{ $message }}</p> @enderror
            </div>
            <div>
                <label for="service_category" class="block">Kategori Layanan Publik (opsional)</label>
                <select id="service_category" name="service_category" class="w-full rounded border border-zinc-400 bg-transparent p-2">
                    <option value="">Belum dikategorikan</option>
                    @foreach ($serviceCategories as $category)
                        <option value="{{ $category['key'] }}" @selected(old('service_category', $target->service_category ?? '') === $category['key'])>
                            {{ $category['label'] }}
                        </option>
                    @endforeach
                </select>
                @error('service_category') <p role="alert">{{ $message }}</p> @enderror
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
