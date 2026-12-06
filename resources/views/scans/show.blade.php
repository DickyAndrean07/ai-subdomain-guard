<x-layouts::app title="Detail scan">
    <div class="space-y-6 p-4" aria-labelledby="scan-detail-heading">
        <div class="section-banner">
            <div>
                <h1 id="scan-detail-heading" class="text-2xl font-semibold">Detail scan #{{ $scan['id'] }}</h1>
                <p class="mt-1">Target: {{ $scan['target_host'] }} · Path: <code>{{ $scan['target_path'] }}</code></p>
                @if ($scan['target_url'])
                    <p class="mt-1 text-sm text-zinc-600 dark:text-zinc-300">URL snapshot scan: <code>{{ $scan['target_url'] }}</code></p>
                @endif
            </div>
            <a class="rounded border border-zinc-400 px-3 py-2 underline focus-visible:outline-2 focus-visible:outline-offset-2" href="{{ route('scans.index') }}">Kembali ke riwayat</a>
        </div>

        <p id="scan-detail-loading" class="sr-only" aria-live="polite">Memuat detail evidence...</p>
        @if ($errorMessage)
            <p class="rounded border border-red-400 p-4" role="alert">{{ $errorMessage }}</p>
        @endif

        <p class="rounded border border-zinc-300 p-4 text-sm text-zinc-700 dark:border-zinc-700 dark:text-zinc-200" role="note">
            Batas pemeriksaan: pemeriksaan hanya melihat beranda saat diperiksa; status <code>no_signal</code> tidak berarti seluruh subdomain bersih karena injeksi sering berada di path dalam.
        </p>

        @php
            $procStatusLabel = static fn (string $st): string => match ($st) {
                'queued' => 'Dalam antrean',
                'running' => 'Sedang berjalan',
                'completed' => 'Selesai',
                'partial' => 'Parsial',
                'failed' => 'Gagal',
                'cancelled' => 'Dibatalkan',
                default => $st,
            };
        @endphp

        <section class="space-y-3 rounded border border-zinc-300 p-4 dark:border-zinc-700" aria-labelledby="unified-summary-heading">
            <div>
                <h2 id="unified-summary-heading" class="text-lg font-semibold">Ringkasan Hasil Pemeriksaan Terpisah</h2>
                <p class="text-xs text-zinc-600 dark:text-zinc-300">
                    Setiap hasil ditampilkan secara mandiri dan tidak digabung menjadi satu vonis tunggal &ldquo;situs aman&rdquo;.
                </p>
            </div>

            @if ($isUnifiedScan)
                <div class="grid gap-3 md:grid-cols-3">
                    {{-- 1. Indikasi judol/SEO spam --}}
                    <article class="space-y-2 rounded border border-zinc-300/80 p-3 dark:border-zinc-700">
                        <h3 class="text-sm font-semibold">Indikasi judol/SEO spam</h3>
                        <p class="text-xs">Status proses: <strong>{{ $procStatusLabel((string) $scan['status']) }}</strong></p>
                        <p class="text-xs text-zinc-700 dark:text-zinc-300">{{ $judolSummaryLabel }}</p>
                        <p class="text-xs text-zinc-600 dark:text-zinc-400">
                            Temuan terhubung: {{ count($occurrences) }} · Observasi: {{ count($observations) }}
                        </p>
                    </article>

                    {{-- 2. Ketersediaan akses (B03) --}}
                    <article class="space-y-2 rounded border border-zinc-300/80 p-3 dark:border-zinc-700">
                        <h3 class="text-sm font-semibold">Ketersediaan akses</h3>
                        @if ($linkedAvailability)
                            <p class="text-xs">Status proses: <strong>{{ $procStatusLabel($linkedAvailability->status) }}</strong></p>
                            <p class="text-sm font-semibold">
                                {{ in_array($linkedAvailability->status, ['queued', 'running'], true) ? $procStatusLabel($linkedAvailability->status) : $linkedAvailability->classificationLabel() }}
                            </p>
                            <p class="break-all font-mono text-xs text-zinc-600 dark:text-zinc-300">{{ $linkedAvailability->target_url }}</p>
                            <p class="text-xs text-zinc-600 dark:text-zinc-300">
                                @if ($linkedAvailability->http_status !== null)
                                    HTTP {{ $linkedAvailability->http_status }} ·
                                @endif
                                {{ $linkedAvailability->attempt_count }}/{{ $linkedAvailability->max_attempts }} percobaan
                                @if ($linkedAvailability->reused_from_scan)
                                    · Bukti HTTP scan dipakai ulang
                                @endif
                            </p>
                            @if ($linkedAvailability->reason)
                                <p class="text-xs text-zinc-600 dark:text-zinc-300">{{ $linkedAvailability->reason }}</p>
                            @endif
                            @if ($linkedAvailability->threshold_reached && $linkedAvailability->in_app_notice)
                                <p role="alert" class="rounded border border-red-500/60 bg-red-500/10 p-2 text-xs text-red-800 dark:text-red-200">
                                    {{ $linkedAvailability->in_app_notice }}
                                </p>
                            @endif
                        @else
                            <p class="text-xs text-zinc-600 dark:text-zinc-300">Tidak ada catatan pemeriksaan ketersediaan yang terhubung ke scan ini.</p>
                        @endif
                    </article>

                    {{-- 3. Sertifikat TLS (B04) --}}
                    <article class="space-y-2 rounded border border-zinc-300/80 p-3 dark:border-zinc-700">
                        <h3 class="text-sm font-semibold">Sertifikat TLS</h3>
                        @if ($linkedCertificate)
                            <p class="text-xs">Status proses: <strong>{{ $procStatusLabel($linkedCertificate->status) }}</strong></p>
                            <p class="text-sm font-semibold">
                                {{ in_array($linkedCertificate->status, ['queued', 'running'], true) ? $procStatusLabel($linkedCertificate->status) : $linkedCertificate->classificationLabel() }}
                            </p>
                            <p class="font-mono text-xs text-zinc-600 dark:text-zinc-300">{{ $linkedCertificate->host_snapshot }}:443</p>
                            @if ($linkedCertificate->days_remaining !== null)
                                <p class="text-xs">Sisa masa berlaku: <strong>{{ $linkedCertificate->days_remaining }} hari</strong></p>
                            @endif
                            <p class="text-xs text-zinc-600 dark:text-zinc-300">
                                Hostname: {{ $linkedCertificate->hostname_matches === true ? 'Cocok' : ($linkedCertificate->hostname_matches === false ? 'Tidak cocok' : 'Belum pasti') }}
                                · Chain: {{ $linkedCertificate->chain_valid === true ? 'Terverifikasi' : ($linkedCertificate->chain_valid === false ? 'Tidak valid' : 'Belum pasti') }}
                            </p>
                            @if ($linkedCertificate->reason)
                                <p class="text-xs text-zinc-600 dark:text-zinc-300">{{ $linkedCertificate->reason }}</p>
                            @endif
                        @else
                            <p class="text-xs text-zinc-600 dark:text-zinc-300">Tidak ada catatan pemeriksaan sertifikat TLS yang terhubung ke scan ini.</p>
                        @endif
                    </article>
                </div>
            @else
                <article class="space-y-1.5 rounded border border-zinc-300/80 p-3 dark:border-zinc-700">
                    <h3 class="text-sm font-semibold">Indikasi judol/SEO spam</h3>
                    <p class="text-xs">Status proses: <strong>{{ $procStatusLabel((string) $scan['status']) }}</strong></p>
                    <p class="text-xs text-zinc-700 dark:text-zinc-300">{{ $judolSummaryLabel }}</p>
                    <p class="text-xs text-zinc-500 dark:text-zinc-400">
                        Riwayat scan lama (khusus judol/SEO spam). Tidak ada data ketersediaan (B03) atau sertifikat TLS (B04) yang dihubungkan secara otomatis ke scan ini.
                    </p>
                </article>
            @endif
        </section>

        @if (! empty($redirectSuggestion) && $scan['target_id'] !== null && $scan['target_version'] !== null)
            <section class="space-y-2 rounded border border-sky-500/60 bg-sky-50/60 p-4 dark:border-sky-400/40 dark:bg-sky-950/20" aria-labelledby="scan-redirect-suggestion-heading">
                <h2 id="scan-redirect-suggestion-heading" class="font-semibold">Saran Halaman Utama dari Redirect Tersimpan</h2>
                <p class="text-sm">
                    Scan ini mencatat redirect HTTP {{ $redirectSuggestion['status'] }} ke alamat HTTPS pada host yang sama:
                    <strong><code>{{ $redirectSuggestion['url'] }}</code></strong>
                </p>
                <p class="text-xs text-zinc-700 dark:text-zinc-300">
                    Klik tombol di bawah hanya mengubah path target menjadi <code>{{ $redirectSuggestion['path'] }}</code>; tidak otomatis mengikuti redirect atau menjalankan scan ulang.
                </p>
                <form method="POST" action="{{ route('targets.apply-redirect-path', $scan['target_id']) }}">
                    @csrf
                    <input type="hidden" name="version" value="{{ $scan['target_version'] }}">
                    <input type="hidden" name="scan_id" value="{{ $redirectSuggestion['scan_id'] }}">
                    <button type="submit" class="rounded border border-sky-600 px-3 py-1.5 text-sm font-medium">Gunakan alamat ini</button>
                </form>
            </section>
        @endif

        <section class="rounded border border-zinc-300 p-4 dark:border-zinc-700" aria-labelledby="lifecycle-heading">
            <h2 id="lifecycle-heading" class="font-semibold">Status lifecycle</h2>
            <dl class="mt-3 grid gap-3 sm:grid-cols-2">
                <div><dt class="font-medium">Status</dt><dd>{{ $scan['status'] }}</dd></div>
                <div><dt class="font-medium">Pemicu</dt><dd>{{ $scan['trigger'] }}</dd></div>
                <div><dt class="font-medium">Mulai</dt><dd>{{ $scan['started_at'] ?? 'Belum dimulai' }}</dd></div>
                <div><dt class="font-medium">Selesai</dt><dd>{{ $scan['finished_at'] ?? 'Belum selesai' }}</dd></div>
                <div><dt class="font-medium">Versi pemeriksa</dt><dd>{{ $scan['checker_version'] }}</dd></div>
                @if ($scan['failure_reason'])
                    <div><dt class="font-medium">Alasan lifecycle</dt><dd>{{ $scan['failure_reason'] }}</dd></div>
                @endif
            </dl>
        </section>

        <section class="rounded border border-zinc-300 p-4 dark:border-zinc-700" aria-labelledby="comparison-heading">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <h2 id="comparison-heading" class="font-semibold">Perbandingan antar-identitas (non-vonis)</h2>
                @if ($comparison['cloaking_hint'])
                    <span class="rounded border border-amber-500 bg-amber-100 px-2 py-1 text-xs font-semibold text-amber-950 dark:bg-amber-950 dark:text-amber-100">Petunjuk tinjauan: indikasi cloaking</span>
                @endif
            </div>
            <p class="mt-2"><strong>{{ $comparison['label'] }}</strong>@if (! str_contains($comparison['label'], $comparison['status'])) <span class="text-sm text-zinc-600 dark:text-zinc-300">({{ $comparison['status'] }})</span>@endif</p>
            <p class="mt-1 text-sm">{{ $comparison['summary'] }}</p>
            @if ($comparison['differences'] !== [])
                <ul class="mt-2 list-disc space-y-1 pl-5 text-sm">
                    @foreach ($comparison['differences'] as $difference)
                        <li>{{ $difference }}</li>
                    @endforeach
                </ul>
            @endif
        </section>

        <section class="space-y-4" aria-labelledby="evidence-heading">
            <div>
                <h2 id="evidence-heading" class="text-xl font-semibold">Evidence dua identitas</h2>
                <p class="text-sm text-zinc-600 dark:text-zinc-300">Judul dan cuplikan ditampilkan sebagai teks tersanitasi dari evidence tersimpan.</p>
            </div>
            @forelse ($observations as $observation)
                <article class="space-y-3 rounded border border-zinc-300 p-4 dark:border-zinc-700" aria-labelledby="observation-{{ $loop->index }}-heading">
                    <h3 id="observation-{{ $loop->index }}-heading" class="font-semibold">{{ $observation['identity'] }}</h3>
                    <dl class="grid gap-3 sm:grid-cols-2">
                        <div><dt class="font-medium">URL diminta</dt><dd class="break-all">{{ $observation['requested_url'] }}</dd></div>
                        <div><dt class="font-medium">Waktu</dt><dd>{{ $observation['request_time'] ?? 'Tidak tersedia' }}</dd></div>
                        <div><dt class="font-medium">HTTP status</dt><dd>{{ $observation['response_status'] ?? 'Tidak tersedia' }}</dd></div>
                        <div><dt class="font-medium">Durasi</dt><dd>{{ $observation['duration_ms'] !== null ? $observation['duration_ms'].' ms' : 'Tidak tersedia' }}</dd></div>
                        <div><dt class="font-medium">Error</dt><dd>{{ $observation['error_type'] ?? 'Tidak ada' }}</dd></div>
                        <div><dt class="font-medium">Terpotong</dt><dd>{{ $observation['is_truncated'] ? 'Ya' : 'Tidak' }}</dd></div>
                    </dl>
                    <div class="space-y-2">
                        <h4 class="font-medium">Hasil analisis konten</h4>
                        <p>Status: <strong>{{ $observation['analysis_status'] ?? 'Belum dianalisis' }}</strong></p>
                        <p>Versi aturan: {{ $observation['analysis_rule_version'] ?? 'Tidak tersedia' }}</p>
                        <p>Alasan: {{ $observation['analysis_reason'] ?? 'Tidak tersedia' }}</p>
                    </div>
                    <div class="space-y-2">
                        <h4 class="font-medium">Judul</h4>
                        <p class="break-words">{{ $observation['html_title'] ?? 'Tidak tersedia' }}</p>
                        <h4 class="font-medium">Cuplikan</h4>
                        <p class="break-words whitespace-pre-wrap">{{ $observation['selected_text_snippet'] ?? 'Tidak tersedia' }}</p>
                    </div>
                </article>
            @empty
                <p class="rounded border border-zinc-300 p-4" role="status">Belum ada evidence pada scan ini.</p>
            @endforelse
        </section>

        <section class="space-y-3" aria-labelledby="finding-heading">
            <h2 id="finding-heading" class="text-xl font-semibold">Temuan terhubung</h2>
            @forelse ($occurrences as $occurrence)
                <article class="rounded border border-zinc-300 p-4 dark:border-zinc-700">
                    <p>Kategori: {{ $occurrence['category'] ?? 'Tidak tersedia' }} · Review: {{ $occurrence['review_status'] ?? 'Tidak tersedia' }} · Severity: {{ $occurrence['severity'] ?? 'Tidak tersedia' }}</p>
                    <p class="mt-2 break-words">{{ $occurrence['evidence_snippet'] ?? 'Tidak tersedia' }}</p>
                    @if ($occurrence['finding_id'])
                        <div class="mt-4 space-y-3 border-t border-zinc-200 pt-3 dark:border-zinc-600">
                            <h3 class="font-medium">Review petugas</h3>
                            @if (session('status'))
                                <p role="status">{{ session('status') }}</p>
                            @endif
                            @error('review')
                                <p role="alert">{{ $message }}</p>
                            @enderror
                            <form method="POST" action="{{ route('findings.review', $occurrence['finding_id']) }}" class="space-y-3">
                                @csrf
                                <div>
                                    <label for="review-status-{{ $loop->index }}" class="block font-medium">Status berikutnya</label>
                                    <select id="review-status-{{ $loop->index }}" name="to_status" class="rounded border border-zinc-400 bg-transparent p-2">
                                        @if ($occurrence['review_status'] === 'needs_review')
                                            <option value="confirmed">confirmed</option>
                                            <option value="dismissed">dismissed</option>
                                        @elseif ($occurrence['review_status'] === 'confirmed')
                                            <option value="resolved">resolved</option>
                                            <option value="needs_review">reopen</option>
                                        @else
                                            <option value="needs_review">reopen</option>
                                        @endif
                                    </select>
                                </div>
                                <div>
                                    <label for="review-note-{{ $loop->index }}" class="block font-medium">Alasan wajib</label>
                                    <textarea id="review-note-{{ $loop->index }}" name="note" required maxlength="2000" rows="3" class="w-full rounded border border-zinc-400 bg-transparent p-2"></textarea>
                                </div>
                                <button type="submit" class="rounded border border-zinc-400 px-3 py-2 focus-visible:outline-2 focus-visible:outline-offset-2">Simpan review</button>
                            </form>
                            @if ($occurrence['review_events'])
                                <ol class="space-y-2" aria-label="Riwayat review">
                                    @foreach ($occurrence['review_events'] as $event)
                                        <li class="rounded border border-zinc-200 p-2 dark:border-zinc-600">
                                            <p>{{ $event['from_status'] }} → {{ $event['to_status'] }} · {{ $event['actor_identifier'] }} · {{ $event['created_at'] }}</p>
                                            <p class="whitespace-pre-wrap break-words">{{ $event['note'] }}</p>
                                        </li>
                                    @endforeach
                                </ol>
                            @else
                                <p role="status">Belum ada riwayat review; finding lama tidak diberi event historis otomatis.</p>
                            @endif
                        </div>
                    @endif
                </article>
            @empty
                <p class="rounded border border-zinc-300 p-4" role="status">Tidak ada temuan terhubung pada scan ini.</p>
            @endforelse
        </section>
    </div>
</x-layouts::app>
