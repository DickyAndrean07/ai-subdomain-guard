<x-layouts::app title="Jadwal Otomatis">
    <div class="max-w-5xl space-y-6 p-4">
        <div class="section-banner">
            <div>
                <p class="kicker">Operasi terjadwal · WIB (Asia/Jakarta)</p>
                <h1>Jadwal Otomatis</h1>
            </div>
            @php
                $isActiveNow = $setting->isAuthorizedAt($nowWib) && $denialReason === null;
                $isExpired = $setting->is_enabled && $setting->authorized_until !== null && $setting->authorized_until->lessThanOrEqualTo($nowWib->utc());
            @endphp
            @if ($isActiveNow)
                <span class="rounded bg-emerald-500/15 px-3 py-1 text-xs font-semibold text-emerald-700 dark:text-emerald-300">
                    Aktif · {{ $setting->run_time_wib }} WIB
                </span>
            @elseif ($isExpired)
                <span class="rounded bg-amber-500/15 px-3 py-1 text-xs font-semibold text-amber-800 dark:text-amber-300">
                    Izin kedaluwarsa
                </span>
            @else
                <span class="rounded bg-zinc-500/15 px-3 py-1 text-xs font-semibold text-zinc-700 dark:text-zinc-300">
                    Nonaktif
                </span>
            @endif
        </div>

        @if (session('status'))
            <p role="status" class="rounded border border-emerald-500/50 bg-emerald-500/10 p-3 text-sm">{{ session('status') }}</p>
        @endif

        @error('schedule') <p role="alert" class="rounded border border-red-500/50 bg-red-500/10 p-3 text-sm text-red-700 dark:text-red-300">{{ $message }}</p> @enderror
        @error('version') <p role="alert" class="rounded border border-red-500/50 bg-red-500/10 p-3 text-sm text-red-700 dark:text-red-300">{{ $message }}</p> @enderror
        @error('run_time_wib') <p role="alert" class="rounded border border-red-500/50 bg-red-500/10 p-3 text-sm text-red-700 dark:text-red-300">{{ $message }}</p> @enderror
        @error('authorized_until_date') <p role="alert" class="rounded border border-red-500/50 bg-red-500/10 p-3 text-sm text-red-700 dark:text-red-300">{{ $message }}</p> @enderror
        @error('unattended_risk_accepted') <p role="alert" class="rounded border border-red-500/50 bg-red-500/10 p-3 text-sm text-red-700 dark:text-red-300">{{ $message }}</p> @enderror

        {{-- Summary cards: Next run, Last cycle, Worst-case budget --}}
        <div class="grid gap-4 md:grid-cols-3">
            <section class="space-y-1.5 rounded border border-zinc-300 p-4 dark:border-zinc-700" aria-labelledby="next-run-heading">
                <h2 id="next-run-heading" class="text-xs font-semibold uppercase tracking-wide text-zinc-500 dark:text-zinc-400">Jadwal berikutnya</h2>
                @if ($nextRunAtWib)
                    <p class="text-lg font-semibold">{{ $nextRunAtWib->format('d M Y, H:i') }} WIB</p>
                    <p class="text-xs text-zinc-600 dark:text-zinc-300">
                        Jendela eksekusi {{ $triggerWindowMinutes }} menit. Jika perangkat mati saat jam jadwal, siklus hari itu dilewati tanpa catch-up.
                    </p>
                @elseif ($isExpired)
                    <p class="text-lg font-semibold text-amber-700 dark:text-amber-300">Izin kedaluwarsa</p>
                    <p class="text-xs text-zinc-600 dark:text-zinc-300">Perpanjang tanggal berakhir izin secara eksplisit bila masih diperlukan.</p>
                @else
                    <p class="text-lg font-semibold">Tidak terjadwal</p>
                    <p class="text-xs text-zinc-600 dark:text-zinc-300">Jadwal Otomatis dalam keadaan nonaktif.</p>
                @endif
            </section>

            <section class="space-y-1.5 rounded border border-zinc-300 p-4 dark:border-zinc-700" aria-labelledby="last-run-heading">
                <h2 id="last-run-heading" class="text-xs font-semibold uppercase tracking-wide text-zinc-500 dark:text-zinc-400">Siklus terakhir</h2>
                @if ($latestRun)
                    <p class="text-lg font-semibold">{{ $latestRun->statusLabel() }}</p>
                    <p class="text-xs text-zinc-600 dark:text-zinc-300">
                        {{ $latestRun->scheduled_date_wib }} · {{ $latestRun->scheduled_time_wib }} WIB
                        @if ($latestRun->queued_scans_count > 0)
                            · {{ $latestRun->completed_scans_count }} selesai / {{ $latestRun->failed_scans_count }} gagal dari {{ $latestRun->queued_scans_count }} halaman
                        @endif
                    </p>
                    @if ($latestRun->skip_reason)
                        <p class="text-xs text-amber-800 dark:text-amber-200">{{ $latestRun->skip_reason }}</p>
                    @endif
                @else
                    <p class="text-lg font-semibold">Belum ada siklus</p>
                    <p class="text-xs text-zinc-600 dark:text-zinc-300">Belum ada riwayat eksekusi jadwal harian yang tercatat.</p>
                @endif
            </section>

            <section class="space-y-1.5 rounded border border-zinc-300 p-4 dark:border-zinc-700" aria-labelledby="budget-heading">
                <h2 id="budget-heading" class="text-xs font-semibold uppercase tracking-wide text-zinc-500 dark:text-zinc-400">Anggaran terburuk per siklus</h2>
                <p class="text-lg font-semibold">{{ $worstCaseHttp }} GET · {{ $worstCaseTls }} koneksi TLS</p>
                <p class="text-xs text-zinc-600 dark:text-zinc-300">
                    Mencakup <strong>{{ $activeTargetCount }} target aktif</strong> dan <strong>{{ $activePageCount }} halaman terdaftar</strong> dalam cakupan resmi
                    (maks 2 GET per halaman termasuk kemungkinan konfirmasi ulang B03, ditambah 1 koneksi TLS B04 sekali per hostname).
                </p>
                @if ($contract)
                    <p class="text-xs text-zinc-500 dark:text-zinc-400">
                        Batas kontrak: maks {{ $contract['max_targets_per_run'] }} target / {{ $contract['max_pages_per_run'] }} halaman per siklus.
                    </p>
                @endif
            </section>
        </div>

        {{-- Rules & separation from manual session --}}
        <section class="space-y-2 rounded border border-zinc-300 p-4 text-xs text-zinc-700 dark:border-zinc-700 dark:text-zinc-300" aria-labelledby="schedule-rules-heading">
            <h2 id="schedule-rules-heading" class="text-sm font-semibold text-zinc-900 dark:text-zinc-100">Aturan keamanan &amp; pemisahan proses</h2>
            <ul class="list-disc space-y-1 pl-5">
                <li><strong>Terpisah dari sesi manual 120 menit:</strong> pemicu <code>scheduled</code> memakai izin operasi tanpa operator yang berbatas masa berlaku serta blok kontrak privat <code>scheduled_daily</code>. Mengaktifkan jadwal tidak melonggarkan tombol scan manual.</li>
                <li><strong>Cakupan otomatis:</strong> setiap siklus hanya memeriksa target berstatus <strong>aktif</strong> di dalam cakupan domain resmi ({{ $approvedDomains !== [] ? collect($approvedDomains)->map(fn (string $d): string => '*.'.$d)->implode(', ') : 'belum dikonfigurasi' }}) beserta seluruh halaman exact terdaftarnya (tanpa discovery dan tanpa follow redirect). Target baru yang diaktifkan otomatis ikut siklus berikutnya.</li>
                <li><strong>Tanpa catch-up:</strong> bila laptop/server mati melewati jendela {{ $triggerWindowMinutes }} menit dari jam jadwal WIB, siklus hari itu dicatat sebagai <em>Terlewat</em> dan tidak pernah dijalankan dua kali pada tanggal WIB yang sama.</li>
                <li><strong>Proses terpisah &amp; status T05-publik:</strong> web server tidak menjalankan scheduler. Proses <code>php artisan schedule:work</code> dan <code>php artisan queue:work database --queue=scans</code> harus dijalankan terpisah. Status <strong>T05-publik strict tetap BLOCKED</strong>.</li>
            </ul>
        </section>

        {{-- Operator Configuration Form --}}
        <section class="space-y-4 rounded border border-zinc-300 p-4 dark:border-zinc-700" aria-labelledby="schedule-config-heading">
            <h2 id="schedule-config-heading" class="text-base font-semibold">Pengaturan Jadwal Harian (WIB)</h2>

            @if ($denialReason !== null)
                <div role="note" class="rounded border border-amber-500/60 bg-amber-500/10 p-3 text-sm text-amber-900 dark:text-amber-200">
                    <strong>Aktivasi Jadwal Otomatis saat ini diblokir:</strong> {{ $denialReason }}
                </div>
                @if (count($contractIssues) > 1)
                    <ul class="list-disc space-y-1 pl-5 text-xs text-red-700 dark:text-red-300">
                        @foreach ($contractIssues as $issue)
                            <li>{{ $issue }}</li>
                        @endforeach
                    </ul>
                @endif
            @endif

            @if ($isPublicDataset && $tablesReady)
                <form method="POST" action="{{ route('public-schedule.update') }}" class="space-y-4"
                      onsubmit="const b=this.querySelector('button[type=submit]'); if(b){b.disabled=true; b.textContent='Menyimpan...';}">
                    @csrf
                    @method('PUT')
                    <input type="hidden" name="version" value="{{ $setting->version }}">

                    <div class="grid gap-4 sm:grid-cols-3">
                        <div>
                            <label for="schedule-enabled" class="block text-sm font-medium">Status jadwal</label>
                            <select id="schedule-enabled" name="is_enabled" class="mt-1 w-full rounded border border-zinc-400 bg-transparent p-2 text-sm">
                                <option value="0" @selected(! old('is_enabled', $setting->is_enabled))>Nonaktif (default aman)</option>
                                @if ($denialReason === null)
                                    <option value="1" @selected((bool) old('is_enabled', $setting->is_enabled))>Aktif — 1x sehari (WIB)</option>
                                @endif
                            </select>
                        </div>

                        <div>
                            <label for="schedule-time" class="block text-sm font-medium">Jam eksekusi harian (WIB)</label>
                            <input id="schedule-time" type="time" name="run_time_wib"
                                   value="{{ old('run_time_wib', $setting->run_time_wib) }}"
                                   required
                                   class="mt-1 w-full rounded border border-zinc-400 bg-transparent p-2 text-sm">
                            <p class="mt-1 text-xs text-zinc-500 dark:text-zinc-400">Zona waktu Asia/Jakarta (WIB).</p>
                        </div>

                        <div>
                            <label for="schedule-expiry" class="block text-sm font-medium">Tanggal berakhir izin (WIB)</label>
                            @php
                                $defaultExpiry = $setting->authorized_until?->timezone('Asia/Jakarta')->format('Y-m-d')
                                    ?? $nowWib->addDays(min(7, $contract['max_days'] ?? 7))->format('Y-m-d');
                            @endphp
                            <input id="schedule-expiry" type="date" name="authorized_until_date"
                                   value="{{ old('authorized_until_date', $defaultExpiry) }}"
                                   min="{{ $nowWib->format('Y-m-d') }}"
                                   @if ($contract) max="{{ $nowWib->addDays($contract['max_days'])->format('Y-m-d') }}" @endif
                                   class="mt-1 w-full rounded border border-zinc-400 bg-transparent p-2 text-sm">
                            @if ($contract)
                                <p class="mt-1 text-xs text-zinc-500 dark:text-zinc-400">Maksimal {{ $contract['max_days'] }} hari dari hari ini.</p>
                            @endif
                        </div>
                    </div>

                    @if ($denialReason === null)
                        <label class="flex items-start gap-2 text-sm">
                            <input type="checkbox" name="unattended_risk_accepted" value="1" class="mt-1"
                                   @checked((bool) old('unattended_risk_accepted', $setting->unattended_risk_accepted))>
                            <span>{{ $riskText }}</span>
                        </label>
                    @endif

                    @if ($setting->updated_by_identifier)
                        <p class="text-xs text-zinc-500 dark:text-zinc-400">
                            Terakhir diperbarui oleh <strong>{{ $setting->updated_by_identifier }}</strong>
                            @if ($setting->updated_at) · {{ $setting->updated_at->timezone('Asia/Jakarta')->format('d M Y H:i') }} WIB @endif
                            @if ($setting->approval_reference) · Referensi: {{ $setting->approval_reference }} @endif
                        </p>
                    @endif

                    <button type="submit" class="rounded border border-zinc-400 px-4 py-2 text-sm font-medium focus:outline-none focus:ring-2 focus:ring-lime-400">
                        Simpan pengaturan jadwal
                    </button>
                </form>
            @endif
        </section>

        {{-- History table --}}
        <section class="space-y-3 rounded border border-zinc-300 p-4 dark:border-zinc-700" aria-labelledby="schedule-history-heading">
            <h2 id="schedule-history-heading" class="text-base font-semibold">Riwayat Siklus Harian ({{ $recentRuns->count() }} terbaru)</h2>
            @if ($recentRuns->isNotEmpty())
                <div class="overflow-x-auto">
                    <table class="w-full border-collapse text-left text-xs">
                        <thead>
                            <tr class="border-b border-zinc-300/70 text-zinc-500 dark:border-zinc-700 dark:text-zinc-400">
                                <th class="py-2 pr-3">Tanggal WIB</th>
                                <th class="py-2 pr-3">Jam</th>
                                <th class="py-2 pr-3">Status</th>
                                <th class="py-2 pr-3">Target / Halaman</th>
                                <th class="py-2 pr-3">Anggaran terburuk</th>
                                <th class="py-2 pr-3">Hasil scan</th>
                                <th class="py-2">Alasan / Catatan</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-zinc-300/40 dark:divide-zinc-800">
                            @foreach ($recentRuns as $run)
                                <tr>
                                    <td class="whitespace-nowrap py-2 pr-3 font-mono">{{ $run->scheduled_date_wib }}</td>
                                    <td class="whitespace-nowrap py-2 pr-3">{{ $run->scheduled_time_wib }} WIB</td>
                                    <td class="whitespace-nowrap py-2 pr-3 font-semibold">{{ $run->statusLabel() }}</td>
                                    <td class="whitespace-nowrap py-2 pr-3">{{ $run->target_count }} target / {{ $run->page_count }} halaman</td>
                                    <td class="whitespace-nowrap py-2 pr-3">{{ $run->worst_case_http_requests }} GET · {{ $run->worst_case_tls_checks }} TLS</td>
                                    <td class="whitespace-nowrap py-2 pr-3">{{ $run->completed_scans_count }} selesai · {{ $run->failed_scans_count }} gagal</td>
                                    <td class="py-2 text-zinc-600 dark:text-zinc-300">{{ $run->skip_reason ?: '-' }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @else
                <p class="text-sm text-zinc-600 dark:text-zinc-300">Belum ada siklus harian yang tercatat.</p>
            @endif
        </section>
    </div>
</x-layouts::app>
