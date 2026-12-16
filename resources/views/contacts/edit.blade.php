<x-layouts::app title="Kontak & Notifikasi Laporan">
    <div class="td-page p-4">
        <div class="section-banner">
            <div>
                <p class="kicker">Routing Laporan · WhatsApp Manual &amp; Telegram Otomatis</p>
                <h1>Kontak &amp; Notifikasi Laporan</h1>
                <p class="mt-1 text-sm">Atur nomor WhatsApp (laporan manual via tombol) dan Telegram Chat ID (notifikasi otomatis saat indikasi ditemukan) secara terpisah untuk tiap divisi.</p>
            </div>
            <a class="td-btn-dark" href="{{ route('dashboard') }}">← Kembali ke Ringkasan</a>
        </div>

        @if (session('status'))
            <p role="status" class="rounded border border-emerald-500/50 bg-emerald-500/10 p-3 text-sm">{{ session('status') }}</p>
        @endif
        @error('contacts')
            <p role="alert" class="rounded border border-red-500/50 bg-red-500/10 p-3 text-sm text-red-700 dark:text-red-300">{{ $message }}</p>
        @enderror
        @error('telegram')
            <p role="alert" class="rounded border border-red-500/50 bg-red-500/10 p-3 text-sm text-red-700 dark:text-red-300">{{ $message }}</p>
        @enderror

        @if ($telegramSchemaReady)
            <section class="td-panel flex flex-col gap-2" aria-label="Status Bot Telegram">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <div>
                        <h2 class="m-0 text-sm font-bold">Status Bot Telegram (Notifikasi Otomatis)</h2>
                        <p class="mt-1 mb-0 text-xs text-zinc-600 dark:text-zinc-300">
                            Token bot dibaca dari <code>.env</code> lokal (tidak pernah disimpan di database atau Git). Anti-spam cooldown aktif: <strong>{{ $telegramCooldownMinutes }} menit</strong> per kasus.
                        </p>
                    </div>
                    <span class="td-pill {{ $telegramGloballyConfigured ? 'is-ok' : 'is-warn' }}">
                        {{ $telegramGloballyConfigured ? 'Bot aktif di .env' : 'Belum diaktifkan di .env' }}
                    </span>
                </div>
                <details class="text-xs text-zinc-600 dark:text-zinc-300">
                    <summary class="cursor-pointer font-semibold">Cara menyiapkan Bot &amp; mendapatkan Chat ID teknisi/grup (1 menit)</summary>
                    <ol class="mt-2 list-decimal space-y-1 pl-5">
                        <li>Di Telegram, cari <strong>@BotFather</strong> → kirim <code>/newbot</code> → beri nama bot (mis. <em>Subdomain Guard</em>) untuk mendapatkan <strong>Bot Token</strong>.</li>
                        <li>Tambahkan <code>TELEGRAM_NOTIFICATIONS_ENABLED=true</code> dan <code>TELEGRAM_BOT_TOKEN=...</code> pada file <code>.env</code> lokal lalu restart web/queue worker.</li>
                        <li>Teknisi penerima cukup membuka bot tersebut dan klik <strong>Start</strong> sekali (atau masukkan bot ke grup divisi).</li>
                        <li>Ambil angka <strong>Chat ID</strong> (mis. lewat <code>@userinfobot</code> untuk akun pribadi, atau ID negatif <code>-100...</code> untuk grup) lalu simpan di jalur divisi di bawah dan klik <strong>Kirim Tes Telegram</strong>.</li>
                    </ol>
                </details>
            </section>
        @endif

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
                                    <div class="flex items-center gap-1">
                                        <span class="td-pill {{ $contact?->hasWhatsappNumber() ? 'is-ok' : 'is-none' }}">
                                            {{ $contact?->hasWhatsappNumber() ? 'WA Siap' : 'WA Kosong' }}
                                        </span>
                                        @if ($telegramSchemaReady)
                                            <span class="td-pill {{ $contact?->isTelegramActive() ? 'is-ok' : 'is-none' }}">
                                                {{ $contact?->isTelegramActive() ? 'TG Aktif' : 'TG Off' }}
                                            </span>
                                        @endif
                                    </div>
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
                                       class="mt-1 w-full rounded border border-zinc-400 bg-transparent p-2 text-sm">
                            </div>

                            <div>
                                <label for="wa-{{ $type }}" class="block text-xs font-semibold">Nomor WhatsApp (Laporan Manual)</label>
                                <input id="wa-{{ $type }}"
                                       name="contacts[{{ $type }}][whatsapp_number]"
                                       value="{{ old("contacts.{$type}.whatsapp_number", $contact?->whatsapp_number ?? '') }}"
                                       maxlength="32"
                                       autocomplete="off"
                                       placeholder="0812xxxx atau 62812xxxx"
                                       class="mt-1 w-full rounded border border-zinc-400 bg-transparent p-2 font-mono text-sm">
                                @error("contacts.{$type}.whatsapp_number")
                                    <p role="alert" class="mt-1 mb-0 text-xs text-red-700 dark:text-red-300">{{ $message }}</p>
                                @enderror
                            </div>

                            @if ($telegramSchemaReady)
                                <div class="border-t border-zinc-700/40 pt-3">
                                    <label for="tg-{{ $type }}" class="block text-xs font-semibold">Telegram Chat ID (Notifikasi Otomatis)</label>
                                    <input id="tg-{{ $type }}"
                                           name="contacts[{{ $type }}][telegram_chat_id]"
                                           value="{{ old("contacts.{$type}.telegram_chat_id", $contact?->telegram_chat_id ?? '') }}"
                                           maxlength="64"
                                           autocomplete="off"
                                           placeholder="Mis. 123456789 atau -1001234567890"
                                           class="mt-1 w-full rounded border border-zinc-400 bg-transparent p-2 font-mono text-sm">
                                    @error("contacts.{$type}.telegram_chat_id")
                                        <p role="alert" class="mt-1 mb-0 text-xs text-red-700 dark:text-red-300">{{ $message }}</p>
                                    @enderror

                                    <label class="mt-2 flex items-center gap-2 text-xs">
                                        <input type="hidden" name="contacts[{{ $type }}][telegram_enabled]" value="0">
                                        <input type="checkbox"
                                               name="contacts[{{ $type }}][telegram_enabled]"
                                               value="1"
                                               @checked((bool) old("contacts.{$type}.telegram_enabled", $contact?->telegram_enabled ?? false))>
                                        <span>Kirim otomatis ke Telegram saat ada indikasi</span>
                                    </label>
                                </div>
                            @endif
                        </section>
                    @endforeach
                </div>

                <div class="td-panel flex flex-wrap items-center justify-between gap-3">
                    <p class="m-0 text-xs text-zinc-600 dark:text-zinc-300">
                        Kontak tersimpan hanya di database lokal. Pesan WA dan Telegram tidak menyertakan HTML mentah atau tautan judi aktif.
                    </p>
                    <button type="submit" class="rounded border border-zinc-400 px-5 py-2 text-sm font-semibold focus:outline-none focus:ring-2 focus:ring-lime-400">
                        Simpan kontak tujuan
                    </button>
                </div>
            </form>

            @if ($telegramSchemaReady)
                <section class="td-panel space-y-3" aria-label="Uji Pengiriman Telegram">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <div>
                            <h2 class="m-0 text-sm font-bold">Uji Koneksi Telegram per Jalur</h2>
                            <p class="mt-1 mb-0 text-xs text-zinc-600 dark:text-zinc-300">Simpan Chat ID di atas terlebih dahulu, lalu kirim pesan uji untuk memastikan bot dapat menjangkau teknisi atau grup.</p>
                        </div>
                        <div class="flex flex-wrap gap-2">
                            @foreach ($definitions as $type => $meta)
                                @php
                                    $contact = $contacts[$type] ?? null;
                                    $canTest = $telegramGloballyConfigured && $contact?->hasTelegramChatId();
                                @endphp
                                <form method="POST" action="{{ route('contacts.test-telegram', ['type' => $type]) }}">
                                    @csrf
                                    <button type="submit"
                                            @disabled(! $canTest)
                                            class="rounded border border-zinc-400 px-3 py-1.5 text-xs font-semibold disabled:cursor-not-allowed disabled:opacity-40">
                                        Kirim Tes: {{ $type === 'judol' ? 'Judol' : ($type === 'availability' ? 'Akses' : 'SSL') }}
                                    </button>
                                </form>
                            @endforeach
                        </div>
                    </div>

                    @if ($recentTelegramLogs->isNotEmpty())
                        <div class="overflow-x-auto">
                            <table class="w-full text-left text-xs">
                                <thead>
                                    <tr class="border-b border-zinc-700/40">
                                        <th class="py-1.5 pr-3">Waktu (WIB)</th>
                                        <th class="py-1.5 pr-3">Jalur</th>
                                        <th class="py-1.5 pr-3">Target</th>
                                        <th class="py-1.5 pr-3">Chat ID</th>
                                        <th class="py-1.5 pr-3">Status</th>
                                        <th class="py-1.5">Keterangan</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach ($recentTelegramLogs as $log)
                                        <tr class="border-b border-zinc-700/20">
                                            <td class="py-1.5 pr-3 font-mono">{{ $log->created_at?->copy()->timezone('Asia/Jakarta')->format('d/m/Y H.i') ?? '-' }}</td>
                                            <td class="py-1.5 pr-3 uppercase">{{ $log->incident_type }}</td>
                                            <td class="py-1.5 pr-3 font-mono">{{ $log->target?->host ?? '-' }}</td>
                                            <td class="py-1.5 pr-3 font-mono">{{ $log->chat_id }}</td>
                                            <td class="py-1.5 pr-3">
                                                <span class="td-pill {{ $log->status === 'sent' ? 'is-ok' : 'is-danger' }}">
                                                    {{ $log->status === 'sent' ? 'Terkirim' : 'Gagal' }}
                                                </span>
                                            </td>
                                            <td class="py-1.5">{{ $log->error_summary ?: ($log->http_status ? 'HTTP '.$log->http_status : 'OK') }}</td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    @endif
                </section>
            @endif

            @if ($activeMutes->isNotEmpty())
                <section class="td-panel space-y-3" aria-label="Kondisi Dibisukan">
                    <div>
                        <h2 class="m-0 text-sm font-bold">Kondisi Dibisukan (Sudah Dicek Operator)</h2>
                        <p class="mt-1 mb-0 text-xs text-zinc-600 dark:text-zinc-300">Kondisi di bawah ini disembunyikan dari kotak <strong>Perlu ditinjau</strong> dan tidak dikirim ke Telegram. Jika muncul masalah lain yang berbeda pada target yang sama, notifikasi tetap aktif.</p>
                    </div>
                    <div class="overflow-x-auto">
                        <table class="w-full text-left text-xs">
                            <thead>
                                <tr class="border-b border-zinc-700/40">
                                    <th class="py-1.5 pr-3">Subdomain</th>
                                    <th class="py-1.5 pr-3">Jalur</th>
                                    <th class="py-1.5 pr-3">Kondisi</th>
                                    <th class="py-1.5 pr-3">Dicatat (WIB)</th>
                                    <th class="py-1.5 text-right">Aksi</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($activeMutes as $mute)
                                    <tr class="border-b border-zinc-700/20">
                                        <td class="py-1.5 pr-3 font-mono">{{ $mute->target?->host ?? '-' }}</td>
                                        <td class="py-1.5 pr-3 uppercase">{{ $mute->incident_type }}</td>
                                        <td class="py-1.5 pr-3 font-mono">{{ $mute->condition_key }}</td>
                                        <td class="py-1.5 pr-3 font-mono">{{ $mute->created_at?->copy()->timezone('Asia/Jakarta')->format('d/m/Y H.i') ?? '-' }}</td>
                                        <td class="py-1.5 text-right">
                                            <form method="POST" action="{{ route('attention-mutes.destroy', $mute) }}" class="inline">
                                                @csrf
                                                @method('DELETE')
                                                <button type="submit" class="rounded border border-zinc-400 px-2.5 py-1 text-xs font-semibold">Aktifkan lagi</button>
                                            </form>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </section>
            @endif
        @endif
    </div>
</x-layouts::app>
