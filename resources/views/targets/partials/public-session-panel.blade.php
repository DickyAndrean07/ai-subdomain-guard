@if ($isPublicDataset)
    <section class="space-y-3 rounded border border-amber-500/50 bg-amber-50/60 p-4 dark:border-amber-400/40 dark:bg-amber-950/20" aria-labelledby="public-session-heading">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <h2 id="public-session-heading" class="font-semibold">Sesi Scan Publik Terbatas</h2>
            @if ($activePublicSession)
                <span class="rounded bg-emerald-600/15 px-2 py-0.5 text-xs font-medium text-emerald-700 dark:text-emerald-300">
                    Sesi aktif sampai {{ $activePublicSession->ends_at->timezone('Asia/Jakarta')->format('d/m/Y H.i') }} WIB
                </span>
            @else
                <span class="rounded bg-zinc-500/15 px-2 py-0.5 text-xs font-medium text-zinc-700 dark:text-zinc-300">
                    Sesi belum aktif
                </span>
            @endif
        </div>

        <p class="text-sm">
            Cakupan domain resmi:
            @if ($publicScopeDomains !== [])
                <strong>{{ collect($publicScopeDomains)->map(fn (string $d): string => '*.'.$d)->implode(', ') }}</strong>
                (hanya hostname literal subdomain dan halaman exact terdaftar — beranda maupun path terdaftar — bukan apex, bukan domain luar; Scan Terpadu indikasi judol/SEO spam + ketersediaan akses maks 2 GET per halaman + 1 koneksi SSL/TLS port 443 per hostname, tanpa discovery, redirect nonaktif, jeda &ge; 2 detik).
            @else
                <strong>Belum dikonfigurasi</strong>.
            @endif
        </p>

        <p class="text-xs text-zinc-700 dark:text-zinc-300">
            Catatan keamanan: izin cakupan domain dari Mas Aris berbeda dari isolasi egress OS penuh. Status <strong>T05-publik tetap BLOCKED</strong>; sesi manual di bawah hanya membuka pemeriksaan berbatas waktu dengan penerimaan risiko operator yang tercatat dan terpisah sepenuhnya dari Jadwal Otomatis.
        </p>

        @error('public_session') <p role="alert" class="text-sm font-medium text-red-700 dark:text-red-300">{{ $message }}</p> @enderror
        @error('risk_accepted') <p role="alert" class="text-sm font-medium text-red-700 dark:text-red-300">{{ $message }}</p> @enderror
        @error('duration_minutes') <p role="alert" class="text-sm font-medium text-red-700 dark:text-red-300">{{ $message }}</p> @enderror

        @if ($publicPreSessionIssues !== [])
            <ul class="list-disc space-y-1 pl-5 text-sm text-red-700 dark:text-red-300">
                @foreach ($publicPreSessionIssues as $issue)
                    <li>{{ $issue }}</li>
                @endforeach
            </ul>
        @elseif ($activePublicSession)
            <div class="flex flex-wrap items-center justify-between gap-3 text-sm">
                <p>
                    Dicatat oleh <strong>{{ $activePublicSession->actor_identifier }}</strong> · referensi: {{ $activePublicSession->approval_reference }}
                </p>
                <form method="POST" action="{{ route('public-scan-sessions.revoke', $activePublicSession) }}">
                    @csrf
                    <button type="submit" class="rounded border border-red-500/60 px-3 py-1.5 text-sm font-medium text-red-700 dark:text-red-300">
                        Akhiri Sesi Sekarang
                    </button>
                </form>
            </div>
        @else
            <form method="POST" action="{{ route('public-scan-sessions.store') }}" class="space-y-3">
                @csrf
                <div class="flex flex-wrap items-center gap-3">
                    <label for="public-session-duration" class="text-sm font-medium">Durasi sesi terbatas</label>
                    <select id="public-session-duration" name="duration_minutes" class="rounded border border-zinc-400 bg-transparent px-2.5 py-1 text-sm">
                        @foreach ([30, 60, 120] as $minutes)
                            @if ($minutes <= $publicMaxSessionMinutes)
                                <option value="{{ $minutes }}" @selected((int) old('duration_minutes', min(60, $publicMaxSessionMinutes)) === $minutes)>{{ $minutes }} menit</option>
                            @endif
                        @endforeach
                        @if ($publicMaxSessionMinutes < 30)
                            <option value="{{ $publicMaxSessionMinutes }}" selected>{{ $publicMaxSessionMinutes }} menit</option>
                        @endif
                    </select>
                </div>

                <label class="flex items-start gap-2 text-sm">
                    <input type="checkbox" name="risk_accepted" value="1" class="mt-1" @checked(old('risk_accepted'))>
                    <span>
                        Saya memahami <strong>T05-publik (isolasi egress OS penuh) tetap BLOCKED</strong> dan menyetujui risiko operasional sesi scan manual untuk Scan Terpadu (indikasi judol/SEO spam + ketersediaan akses maks 2 GET per halaman terdaftar + 1 koneksi SSL/TLS port 443 per hostname, tanpa redirect, jeda &ge; 2 detik) hanya pada halaman exact terdaftar di bawah cakupan domain resmi.
                    </span>
                </label>

                <button type="submit" class="rounded border border-amber-600 px-4 py-2 text-sm font-medium">
                    Aktifkan Sesi Scan Publik
                </button>
            </form>
        @endif
    </section>
@endif
