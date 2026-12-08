<x-layouts::app title="Jadwal Otomatis">
    @php
        $isActiveNow = $setting->isAuthorizedAt($nowWib) && $denialReason === null;
        $isExpired = $setting->is_enabled && $setting->authorized_until !== null && $setting->authorized_until->lessThanOrEqualTo($nowWib->utc());
        $selectedEnabled = (bool) old('is_enabled', $setting->is_enabled) && $denialReason === null;
        $defaultExpiry = $setting->authorized_until?->timezone('Asia/Jakarta')->format('Y-m-d')
            ?? $nowWib->addDays(min(7, $contract['max_days'] ?? 7))->format('Y-m-d');
    @endphp

    <div class="td-page p-4">
        {{-- Top Banner --}}
        <div class="section-banner">
            <div>
                <p class="kicker">Operasi terjadwal · WIB (Asia/Jakarta)</p>
                <h1>Jadwal Otomatis</h1>
            </div>
            @if ($isActiveNow)
                <span class="td-pill is-ok">● Aktif · {{ $setting->run_time_wib }} WIB</span>
            @elseif ($isExpired)
                <span class="td-pill is-warn">● Izin kedaluwarsa</span>
            @else
                <span class="td-pill is-none">● Nonaktif</span>
            @endif
        </div>

        {{-- Feedback & Validation --}}
        @if (session('status'))
            <p role="status" class="rounded border border-emerald-500/50 bg-emerald-500/10 p-3 text-sm">{{ session('status') }}</p>
        @endif
        @error('schedule') <p role="alert" class="rounded border border-red-500/50 bg-red-500/10 p-3 text-sm text-red-700 dark:text-red-300">{{ $message }}</p> @enderror
        @error('version') <p role="alert" class="rounded border border-red-500/50 bg-red-500/10 p-3 text-sm text-red-700 dark:text-red-300">{{ $message }}</p> @enderror
        @error('run_time_wib') <p role="alert" class="rounded border border-red-500/50 bg-red-500/10 p-3 text-sm text-red-700 dark:text-red-300">{{ $message }}</p> @enderror
        @error('authorized_until_date') <p role="alert" class="rounded border border-red-500/50 bg-red-500/10 p-3 text-sm text-red-700 dark:text-red-300">{{ $message }}</p> @enderror
        @error('unattended_risk_accepted') <p role="alert" class="rounded border border-red-500/50 bg-red-500/10 p-3 text-sm text-red-700 dark:text-red-300">{{ $message }}</p> @enderror

        {{-- 3 Summary KPI Cards --}}
        <div class="sch-kpi-3">
            <section class="sch-kpi is-dark" aria-labelledby="next-run-heading">
                <h2 id="next-run-heading" class="sch-kpi-label">Jadwal berikutnya</h2>
                @if ($nextRunAtWib)
                    <p class="sch-kpi-num">{{ $nextRunAtWib->format('d M Y, H:i') }} WIB</p>
                    <p class="sch-kpi-desc">Jendela {{ $triggerWindowMinutes }} menit. Jika perangkat mati saat jam jadwal, siklus hari itu dilewati tanpa catch-up.</p>
                @elseif ($isExpired)
                    <p class="sch-kpi-num" style="color:#ffdb77">Izin kedaluwarsa</p>
                    <p class="sch-kpi-desc">Perpanjang tanggal berakhir izin secara eksplisit bila masih diperlukan.</p>
                @else
                    <p class="sch-kpi-num">Tidak terjadwal</p>
                    <p class="sch-kpi-desc">Jadwal Otomatis dalam keadaan nonaktif.</p>
                @endif
            </section>

            <section class="sch-kpi" aria-labelledby="last-run-heading">
                <h2 id="last-run-heading" class="sch-kpi-label">Siklus terakhir</h2>
                @if ($latestRun)
                    <p class="sch-kpi-num">{{ $latestRun->statusLabel() }}</p>
                    <p class="sch-kpi-desc">
                        {{ $latestRun->scheduled_date_wib }} · {{ $latestRun->scheduled_time_wib }} WIB
                        @if ($latestRun->queued_scans_count > 0)
                            · {{ $latestRun->completed_scans_count }} selesai / {{ $latestRun->failed_scans_count }} gagal dari {{ $latestRun->queued_scans_count }} halaman
                        @endif
                    </p>
                    @if ($latestRun->skip_reason)
                        <p class="m-0 text-xs text-amber-800 dark:text-amber-200">{{ $latestRun->skip_reason }}</p>
                    @endif
                @else
                    <p class="sch-kpi-num">Belum ada siklus</p>
                    <p class="sch-kpi-desc">Belum ada riwayat eksekusi jadwal harian yang tercatat.</p>
                @endif
            </section>

            <section class="sch-kpi" aria-labelledby="budget-heading">
                <h2 id="budget-heading" class="sch-kpi-label">Batas maksimal request per hari</h2>
                <p class="sch-kpi-num">{{ $worstCaseHttp }} GET · {{ $worstCaseTls }} koneksi TLS</p>
                <p class="sch-kpi-desc">
                    <strong>{{ $activeTargetCount }} target aktif</strong> · <strong>{{ $activePageCount }} halaman terdaftar</strong>
                    @if ($contract)
                        (batas kontrak: maks {{ $contract['max_targets_per_run'] }} target / {{ $contract['max_pages_per_run'] }} halaman).
                    @endif
                </p>
            </section>
        </div>

        {{-- Operator Configuration Form --}}
        <section class="td-panel" aria-labelledby="schedule-config-heading">
            <div class="td-panel-head">
                <div>
                    <h2 id="schedule-config-heading">Pengaturan Jadwal Harian (WIB)</h2>
                    <p>Atur jam pemeriksaan otomatis harian dan tanggal berakhir izin operasional untuk cakupan {{ $approvedDomains !== [] ? collect($approvedDomains)->map(fn (string $d): string => '*.'.$d)->implode(', ') : 'resmi' }}.</p>
                </div>
            </div>

            @if ($denialReason !== null)
                <div role="note" class="mb-4 rounded border border-amber-500/60 bg-amber-500/10 p-3 text-sm text-amber-900 dark:text-amber-200">
                    <strong>Aktivasi Jadwal Otomatis saat ini diblokir:</strong> {{ $denialReason }}
                </div>
                @if (count($contractIssues) > 1)
                    <ul class="mb-4 list-disc space-y-1 pl-5 text-xs text-red-700 dark:text-red-300">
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

                    <div>
                        <span class="mb-2 block text-sm font-medium">Status jadwal</span>
                        <div class="sch-seg-grid">
                            <label class="sch-seg-option">
                                <input type="radio" name="is_enabled" value="0" @checked(! $selectedEnabled)>
                                <div>
                                    <strong>Nonaktif (default aman)</strong>
                                    <span>Tidak menjalankan scan publik otomatis</span>
                                </div>
                            </label>

                            @if ($denialReason === null)
                                <label class="sch-seg-option">
                                    <input type="radio" name="is_enabled" value="1" @checked($selectedEnabled)>
                                    <div>
                                        <strong>Aktif — 1× sehari (WIB)</strong>
                                        <span>Periksa semua target aktif terdaftar sesuai jam pilihan</span>
                                    </div>
                                </label>
                            @endif
                        </div>
                    </div>

                    @php
                        $selectedTime = (string) old('run_time_wib', $setting->run_time_wib);
                        $describeTimeWib = static function (string $hhmm): string {
                            if (preg_match('/^(\d{2}):(\d{2})$/', $hhmm, $m) !== 1) {
                                return $hhmm.' WIB';
                            }
                            $h = (int) $m[1];
                            $min = (int) $m[2];
                            $part = match (true) {
                                $h === 0 && $min === 0 => 'tengah malam / dini hari',
                                $h < 5 => 'dini hari',
                                $h < 11 => 'pagi',
                                $h < 15 => 'siang',
                                $h < 18 => 'sore',
                                default => 'malam',
                            };

                            return "{$hhmm} WIB ({$part})";
                        };
                    @endphp
                    <div class="sch-form-grid">
                        <div data-schedule-time-scope>
                            <label for="schedule-time" class="block text-sm font-medium">Jam eksekusi harian (WIB)</label>
                            <input id="schedule-time" type="time" name="run_time_wib"
                                   value="{{ $selectedTime }}"
                                   required
                                   data-schedule-time-input
                                   class="mt-1 w-full rounded border border-zinc-400 bg-transparent p-2 text-sm">
                            <p class="mt-1.5 mb-0 text-xs text-zinc-600 dark:text-zinc-300" aria-live="polite" data-schedule-time-preview>
                                Akan disimpan sebagai: <strong data-schedule-time-label>{{ $describeTimeWib($selectedTime) }}</strong>
                                <span data-schedule-midnight-hint @class(['block mt-0.5 text-amber-700 dark:text-amber-300', 'hidden' => ! str_starts_with($selectedTime, '00:')])>
                                    Catatan: 12:xx AM di browser = tengah malam (00:xx). Untuk jam 12 siang, pilih 12:00 PM atau klik tombol 12:00.
                                </span>
                            </p>
                            <div class="sch-presets" aria-label="Pilihan cepat jam WIB">
                                @foreach (['02:00', '05:00', '07:00', '12:00', '21:00'] as $presetTime)
                                    <button type="button" class="sch-preset-chip" data-schedule-time-preset="{{ $presetTime }}">
                                        {{ $presetTime }}
                                    </button>
                                @endforeach
                            </div>
                        </div>

                        <div>
                            <label for="schedule-expiry" class="block text-sm font-medium">Tanggal berakhir izin (WIB)</label>
                            <input id="schedule-expiry" type="date" name="authorized_until_date"
                                   value="{{ old('authorized_until_date', $defaultExpiry) }}"
                                   min="{{ $nowWib->format('Y-m-d') }}"
                                   @if ($contract) max="{{ $nowWib->addDays($contract['max_days'])->format('Y-m-d') }}" @endif
                                   class="mt-1 w-full rounded border border-zinc-400 bg-transparent p-2 text-sm">
                            @if ($contract)
                                <p class="mt-1 text-xs text-zinc-500 dark:text-zinc-400">Otomatis berhenti setelah tanggal ini (maks {{ $contract['max_days'] }} hari).</p>
                            @endif
                        </div>
                    </div>

                    @if ($denialReason === null)
                        <label class="sch-consent">
                            <input type="checkbox" name="unattended_risk_accepted" value="1"
                                   @checked((bool) old('unattended_risk_accepted', $setting->unattended_risk_accepted))>
                            <span>{{ $riskText }}</span>
                        </label>
                    @endif

                    <div class="flex flex-wrap items-center justify-between gap-3 pt-1">
                        <div class="text-xs text-zinc-500 dark:text-zinc-400">
                            @if ($setting->updated_by_identifier)
                                Terakhir diperbarui oleh <strong>{{ $setting->updated_by_identifier }}</strong>
                                @if ($setting->updated_at) · {{ $setting->updated_at->timezone('Asia/Jakarta')->format('d M Y H:i') }} WIB @endif
                                @if ($setting->approval_reference) · Ref: {{ $setting->approval_reference }} @endif
                            @else
                                Zona waktu Asia/Jakarta (WIB) · Status T05-publik tetap BLOCKED.
                            @endif
                        </div>
                        <button type="submit" class="rounded border border-zinc-400 px-5 py-2 text-sm font-semibold focus:outline-none focus:ring-2 focus:ring-lime-400">
                            Simpan pengaturan jadwal
                        </button>
                    </div>
                </form>
            @endif
        </section>

        {{-- History Table --}}
        <section class="td-panel" aria-labelledby="schedule-history-heading">
            <div class="td-panel-head">
                <div>
                    <h2 id="schedule-history-heading">Riwayat Siklus Harian ({{ $recentRuns->count() }} terbaru)</h2>
                    <p>Menampilkan siklus selesai, gagal, dilewati, maupun terlewat.</p>
                </div>
            </div>

            @if ($recentRuns->isNotEmpty())
                <div class="overflow-x-auto">
                    <table class="w-full border-collapse text-left text-xs">
                        <thead>
                            <tr class="border-b border-zinc-300/70 text-zinc-500 dark:border-zinc-700 dark:text-zinc-400">
                                <th class="py-2 pr-3">Tanggal WIB</th>
                                <th class="py-2 pr-3">Jam</th>
                                <th class="py-2 pr-3">Status</th>
                                <th class="py-2 pr-3">Target / Halaman</th>
                                <th class="py-2 pr-3">Batas request</th>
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
                <div class="sch-empty">
                    Belum ada siklus harian yang tercatat.
                </div>
            @endif
        </section>
    </div>
</x-layouts::app>
