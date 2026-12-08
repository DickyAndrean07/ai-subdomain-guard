<x-layouts::app title="Kontak Tujuan Laporan">
    <div class="td-page p-4">
        <div class="section-banner">
            <div>
                <p class="kicker">Routing Laporan · Human-in-the-Loop</p>
                <h1>Kontak Tujuan Laporan WhatsApp</h1>
                <p class="mt-1 text-sm">Atur divisi dan nomor WhatsApp terpisah untuk tiap jenis indikasi. Tombol lapor membuka draf pesan tersanitasi agar operator tetap meninjau sebelum mengirim.</p>
            </div>
            <a class="td-btn-dark" href="{{ route('dashboard') }}">← Kembali ke Ringkasan</a>
        </div>

        @if (session('status'))
            <p role="status" class="rounded border border-emerald-500/50 bg-emerald-500/10 p-3 text-sm">{{ session('status') }}</p>
        @endif
        @error('contacts')
            <p role="alert" class="rounded border border-red-500/50 bg-red-500/10 p-3 text-sm text-red-700 dark:text-red-300">{{ $message }}</p>
        @enderror

        @if (! $tableReady)
            <div role="note" class="rounded border border-amber-500/60 bg-amber-500/10 p-4 text-sm text-amber-900 dark:text-amber-200">
                Tabel <code>incident_contacts</code> belum dimigrasikan pada database aktif ini. Jalankan migrasi terlebih dahulu untuk menyimpan kontak PIC.
            </div>
        @else
            <form method="POST" action="{{ route('contacts.update') }}" class="space-y-4">
                @csrf
                @method('PUT')

                <div class="sch-kpi-3">
                    @foreach ($definitions as $type => $meta)
                        @php $contact = $contacts[$type] ?? null; @endphp
                        <section class="td-panel flex flex-col gap-3" aria-labelledby="contact-{{ $type }}-heading">
                            <div>
                                <div class="flex items-center justify-between gap-2">
                                    <h2 id="contact-{{ $type }}-heading" class="m-0 text-base font-bold">{{ $meta['label'] }}</h2>
                                    <span class="td-pill {{ $contact?->hasWhatsappNumber() ? 'is-ok' : 'is-none' }}">
                                        {{ $contact?->hasWhatsappNumber() ? 'Siap' : 'Belum diisi' }}
                                    </span>
                                </div>
                                <p class="mt-1 mb-0 text-xs text-zinc-600 dark:text-zinc-300">{{ $meta['description'] }}</p>
                            </div>

                            <div>
                                <label for="division-{{ $type }}" class="block text-xs font-semibold">Nama Divisi / Bidang</label>
                                <input id="division-{{ $type }}"
                                       name="contacts[{{ $type }}][division_name]"
                                       value="{{ old("contacts.{$type}.division_name", $contact?->division_name ?? $meta['default_division']) }}"
                                       maxlength="150"
                                       class="mt-1 w-full rounded border border-zinc-400 bg-transparent p-2 text-sm">
                            </div>

                            <div>
                                <label for="pic-{{ $type }}" class="block text-xs font-semibold">Nama PIC (opsional)</label>
                                <input id="pic-{{ $type }}"
                                       name="contacts[{{ $type }}][pic_name]"
                                       value="{{ old("contacts.{$type}.pic_name", $contact?->pic_name ?? '') }}"
                                       maxlength="150"
                                       placeholder="Mis. Mas Aris / Tim Infrastruktur"
                                       class="mt-1 w-full rounded border border-zinc-400 bg-transparent p-2 text-sm">
                            </div>

                            <div>
                                <label for="wa-{{ $type }}" class="block text-xs font-semibold">Nomor WhatsApp</label>
                                <input id="wa-{{ $type }}"
                                       name="contacts[{{ $type }}][whatsapp_number]"
                                       value="{{ old("contacts.{$type}.whatsapp_number", $contact?->whatsapp_number ?? '') }}"
                                       maxlength="32"
                                       autocomplete="off"
                                       placeholder="0812xxxx atau 62812xxxx"
                                       class="mt-1 w-full rounded border border-zinc-400 bg-transparent p-2 font-mono text-sm">
                                <p class="mt-1 mb-0 text-xs text-zinc-500 dark:text-zinc-400">Otomatis dinormalisasi ke format internasional <code>628...</code>. Kosongkan jika belum ingin mengaktifkan jalur ini.</p>
                                @error("contacts.{$type}.whatsapp_number")
                                    <p role="alert" class="mt-1 mb-0 text-xs text-red-700 dark:text-red-300">{{ $message }}</p>
                                @enderror
                            </div>
                        </section>
                    @endforeach
                </div>

                <div class="td-panel flex flex-wrap items-center justify-between gap-3">
                    <p class="m-0 text-xs text-zinc-600 dark:text-zinc-300">
                        Nomor tersimpan hanya di database lokal (tidak dikirim ke Git). Pesan WA yang dihasilkan tidak menyertakan HTML mentah atau tautan judi aktif.
                    </p>
                    <button type="submit" class="rounded border border-zinc-400 px-5 py-2 text-sm font-semibold focus:outline-none focus:ring-2 focus:ring-lime-400">
                        Simpan kontak tujuan
                    </button>
                </div>
            </form>
        @endif
    </div>
</x-layouts::app>
