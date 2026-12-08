<x-layouts::app title="Detail scan">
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

        $scanPillClass = static fn (string $st): string => match ($st) {
            'completed' => 'is-ok',
            'partial' => 'is-warn',
            'failed' => 'is-danger',
            'queued', 'running' => 'is-sky',
            default => 'is-none',
        };
    @endphp

    <div class="td-page p-4" aria-labelledby="scan-detail-heading">
        <div class="section-banner">
            <div class="min-w-0 flex-1">
                <p class="kicker">
                    <a class="underline" href="{{ route('scans.index') }}">← Kembali ke riwayat</a>
                    · Pemicu: {{ $scan['trigger'] }}
                </p>
                <h1 id="scan-detail-heading">Detail scan #{{ $scan['id'] }}</h1>
                <div class="td-banner-meta">
                    <span>Target: {{ $scan['target_host'] }} · Path: <code>{{ $scan['target_path'] }}</code></span>
                    <span class="td-pill {{ $scanPillClass((string) $scan['status']) }}">{{ $scan['status'] }}</span>
                </div>
                @if ($scan['target_url'])
                    <p class="mt-1 mb-0 text-xs">URL snapshot scan: <code>{{ $scan['target_url'] }}</code></p>
                @endif
            </div>
            <div class="td-banner-actions">
                <a class="td-btn-dark" href="{{ route('scans.index') }}">Kembali ke riwayat</a>
            </div>
        </div>

        <p id="scan-detail-loading" class="sr-only" aria-live="polite">Memuat detail evidence...</p>
        @if ($errorMessage)
            <p class="rounded border border-red-500/50 bg-red-500/10 p-4 text-sm text-red-700 dark:text-red-300" role="alert">{{ $errorMessage }}</p>
        @endif

        <p class="m-0 rounded border border-zinc-300/80 bg-zinc-500/5 px-4 py-3 text-xs text-zinc-700 dark:border-zinc-700 dark:text-zinc-200" role="note">
            Batas pemeriksaan: pemeriksaan hanya melihat beranda saat diperiksa; status <code>no_signal</code> tidak berarti seluruh subdomain bersih karena injeksi sering berada di path dalam.
        </p>

        {{-- Separate 3-card Unified Summary --}}
        <section class="td-panel" aria-labelledby="unified-summary-heading">
            <div class="td-panel-head">
                <div>
                    <h2 id="unified-summary-heading">Ringkasan Hasil Pemeriksaan Terpisah</h2>
                    <p>Setiap hasil ditampilkan secara mandiri dan tidak digabung menjadi satu vonis tunggal &ldquo;situs aman&rdquo;.</p>
                </div>
            </div>

            @if ($isUnifiedScan)
                <div class="sch-kpi-3">
                    {{-- 1. Indikasi judol/SEO spam --}}
                    <article class="sch-kpi is-dark">
                        <h3 class="sch-kpi-label">Indikasi judol/SEO spam</h3>
                        <p class="sch-kpi-num text-base">{{ $judolSummaryLabel }}</p>
                        <p class="sch-kpi-desc">
                            Status proses: <strong>{{ $procStatusLabel((string) $scan['status']) }}</strong>
                            · Temuan terhubung: {{ count($occurrences) }} · Observasi: {{ count($observations) }}
                        </p>
                        @if ($waReports['judol']['show'])
                            <div class="mt-2.5">
                                @if ($waReports['judol']['url'])
                                    <a href="{{ $waReports['judol']['url'] }}" target="_blank" rel="noopener noreferrer" class="wa-btn is-dark">
                                        Laporkan ke {{ $waReports['judol']['division'] }} via WA →
                                    </a>
                                @else
                                    <a href="{{ route('contacts.edit') }}" class="td-btn-dark text-xs">
                                        Atur WA {{ $waReports['judol']['division'] }}
                                    </a>
                                @endif
                            </div>
                        @endif
                    </article>

                    {{-- 2. Ketersediaan akses (B03) --}}
                    <article class="sch-kpi">
                        <h3 class="sch-kpi-label">Ketersediaan akses</h3>
                        @if ($linkedAvailability)
                            <p class="sch-kpi-num text-base">
                                {{ in_array($linkedAvailability->status, ['queued', 'running'], true) ? $procStatusLabel($linkedAvailability->status) : $linkedAvailability->classificationLabel() }}
                            </p>
                            <p class="sch-kpi-desc">
                                Status proses: <strong>{{ $procStatusLabel($linkedAvailability->status) }}</strong>
                                @if ($linkedAvailability->http_status !== null)
                                    · HTTP {{ $linkedAvailability->http_status }}
                                @endif
                                · {{ $linkedAvailability->attempt_count }}/{{ $linkedAvailability->max_attempts }} percobaan
                                @if ($linkedAvailability->reused_from_scan)
                                    · Bukti HTTP scan dipakai ulang
                                @endif
                            </p>
                            <p class="m-0 break-all font-mono text-xs text-zinc-500 dark:text-zinc-400">{{ $linkedAvailability->target_url }}</p>
                            @if ($linkedAvailability->reason)
                                <p class="sch-kpi-desc">{{ $linkedAvailability->reason }}</p>
                            @endif
                            @if ($linkedAvailability->threshold_reached && $linkedAvailability->in_app_notice)
                                <p role="alert" class="rounded border border-red-500/60 bg-red-500/10 p-2 text-xs text-red-800 dark:text-red-200">
                                    {{ $linkedAvailability->in_app_notice }}
                                </p>
                            @endif
                            @if ($waReports['availability']['show'])
                                <div class="mt-2.5">
                                    @if ($waReports['availability']['url'])
                                        <a href="{{ $waReports['availability']['url'] }}" target="_blank" rel="noopener noreferrer" class="wa-btn">
                                            Laporkan ke {{ $waReports['availability']['division'] }} via WA →
                                        </a>
                                    @else
                                        <a href="{{ route('contacts.edit') }}" class="inline-flex items-center rounded border border-emerald-600/50 px-2.5 py-1 text-xs font-medium text-emerald-700 dark:text-emerald-300">
                                            Atur WA {{ $waReports['availability']['division'] }}
                                        </a>
                                    @endif
                                </div>
                            @endif
                        @else
                            <p class="sch-kpi-desc">Tidak ada catatan pemeriksaan ketersediaan yang terhubung ke scan ini.</p>
                        @endif
                    </article>

                    {{-- 3. Sertifikat TLS (B04) --}}
                    <article class="sch-kpi">
                        <h3 class="sch-kpi-label">Sertifikat TLS</h3>
                        @if ($linkedCertificate)
                            <p class="sch-kpi-num text-base">
                                {{ in_array($linkedCertificate->status, ['queued', 'running'], true) ? $procStatusLabel($linkedCertificate->status) : $linkedCertificate->classificationLabel() }}
                                @if ($linkedCertificate->days_remaining !== null)
                                    · {{ $linkedCertificate->days_remaining }} hari
                                @endif
                            </p>
                            <p class="sch-kpi-desc">
                                Status proses: <strong>{{ $procStatusLabel($linkedCertificate->status) }}</strong>
                                · Hostname: {{ $linkedCertificate->hostname_matches === true ? 'Cocok' : ($linkedCertificate->hostname_matches === false ? 'Tidak cocok' : 'Belum pasti') }}
                                · Chain: {{ $linkedCertificate->chain_valid === true ? 'Terverifikasi' : ($linkedCertificate->chain_valid === false ? 'Tidak valid' : 'Belum pasti') }}
                            </p>
                            <p class="m-0 font-mono text-xs text-zinc-500 dark:text-zinc-400">{{ $linkedCertificate->host_snapshot }}:443</p>
                            @if ($linkedCertificate->reason)
                                <p class="sch-kpi-desc">{{ $linkedCertificate->reason }}</p>
                            @endif
                            @if ($waReports['certificate']['show'])
                                <div class="mt-2.5">
                                    @if ($waReports['certificate']['url'])
                                        <a href="{{ $waReports['certificate']['url'] }}" target="_blank" rel="noopener noreferrer" class="wa-btn">
                                            Laporkan ke {{ $waReports['certificate']['division'] }} via WA →
                                        </a>
                                    @else
                                        <a href="{{ route('contacts.edit') }}" class="inline-flex items-center rounded border border-emerald-600/50 px-2.5 py-1 text-xs font-medium text-emerald-700 dark:text-emerald-300">
                                            Atur WA {{ $waReports['certificate']['division'] }}
                                        </a>
                                    @endif
                                </div>
                            @endif
                        @else
                            <p class="sch-kpi-desc">Tidak ada catatan pemeriksaan sertifikat TLS yang terhubung ke scan ini.</p>
                        @endif
                    </article>
                </div>
            @else
                <article class="sch-kpi is-dark">
                    <h3 class="sch-kpi-label">Indikasi judol/SEO spam</h3>
                    <p class="sch-kpi-num text-base">{{ $judolSummaryLabel }}</p>
                    <p class="sch-kpi-desc">
                        Status proses: <strong>{{ $procStatusLabel((string) $scan['status']) }}</strong> · Riwayat scan lama (khusus judol/SEO spam). Tidak ada data ketersediaan akses atau sertifikat SSL/TLS yang dihubungkan secara otomatis ke scan ini.
                    </p>
                    @if ($waReports['judol']['show'])
                        <div class="mt-2.5">
                            @if ($waReports['judol']['url'])
                                <a href="{{ $waReports['judol']['url'] }}" target="_blank" rel="noopener noreferrer" class="wa-btn is-dark">
                                    Laporkan ke {{ $waReports['judol']['division'] }} via WA →
                                </a>
                            @else
                                <a href="{{ route('contacts.edit') }}" class="td-btn-dark text-xs">
                                    Atur WA {{ $waReports['judol']['division'] }}
                                </a>
                            @endif
                        </div>
                    @endif
                </article>
            @endif
        </section>

        @if (! empty($redirectSuggestion) && $scan['target_id'] !== null && $scan['target_version'] !== null)
            <section class="flex flex-wrap items-center justify-between gap-3 rounded border border-sky-500/60 bg-sky-50/70 p-4 dark:border-sky-400/40 dark:bg-sky-950/20" aria-labelledby="scan-redirect-suggestion-heading">
                <div class="space-y-1">
                    <h2 id="scan-redirect-suggestion-heading" class="text-sm font-semibold">Saran Halaman Utama dari Redirect Tersimpan</h2>
                    <p class="text-sm">
                        Scan ini mencatat redirect HTTP {{ $redirectSuggestion['status'] }} ke
                        <strong><code>{{ $redirectSuggestion['url'] }}</code></strong>
                        <span class="text-xs text-zinc-600 dark:text-zinc-300">(hanya mengubah path, tidak otomatis scan ulang).</span>
                    </p>
                </div>
                <form method="POST" action="{{ route('targets.apply-redirect-path', $scan['target_id']) }}">
                    @csrf
                    <input type="hidden" name="version" value="{{ $scan['target_version'] }}">
                    <input type="hidden" name="scan_id" value="{{ $redirectSuggestion['scan_id'] }}">
                    <button type="submit" class="rounded border border-sky-600 px-3 py-1.5 text-sm font-medium">Gunakan alamat ini</button>
                </form>
            </section>
        @endif

        {{-- Lifecycle & Comparison side-by-side --}}
        <div class="grid gap-4 lg:grid-cols-2">
            <section class="td-panel" aria-labelledby="lifecycle-heading">
                <div class="td-panel-head">
                    <h2 id="lifecycle-heading">Status lifecycle</h2>
                </div>
                <dl class="td-tls-grid">
                    <div class="td-tls-cell"><dt>Status</dt><dd>{{ $scan['status'] }}</dd></div>
                    <div class="td-tls-cell"><dt>Pemicu</dt><dd>{{ $scan['trigger'] }}</dd></div>
                    <div class="td-tls-cell"><dt>Mulai</dt><dd class="font-mono text-xs">{{ $scan['started_at'] ?? 'Belum dimulai' }}</dd></div>
                    <div class="td-tls-cell"><dt>Selesai</dt><dd class="font-mono text-xs">{{ $scan['finished_at'] ?? 'Belum selesai' }}</dd></div>
                    <div class="td-tls-cell sm:col-span-2"><dt>Versi pemeriksa</dt><dd class="font-mono text-xs">{{ $scan['checker_version'] }}</dd></div>
                    @if ($scan['failure_reason'])
                        <div class="td-tls-cell sm:col-span-2"><dt>Alasan lifecycle</dt><dd>{{ $scan['failure_reason'] }}</dd></div>
                    @endif
                </dl>
            </section>

            <section class="td-panel" aria-labelledby="comparison-heading">
                <div class="td-panel-head">
                    <h2 id="comparison-heading">Perbandingan antar-identitas (non-vonis)</h2>
                    @if ($comparison['cloaking_hint'])
                        <span class="td-pill is-warn">Petunjuk tinjauan: indikasi cloaking</span>
                    @endif
                </div>
                <p class="m-0 font-semibold">
                    {{ $comparison['label'] }}
                    @if (! str_contains($comparison['label'], $comparison['status']))
                        <span class="text-xs font-normal text-zinc-500 dark:text-zinc-400">({{ $comparison['status'] }})</span>
                    @endif
                </p>
                <p class="mt-2 text-sm text-zinc-700 dark:text-zinc-300">{{ $comparison['summary'] }}</p>
                @if ($comparison['differences'] !== [])
                    <ul class="mt-2 list-disc space-y-1 pl-5 text-sm">
                        @foreach ($comparison['differences'] as $difference)
                            <li>{{ $difference }}</li>
                        @endforeach
                    </ul>
                @endif
            </section>
        </div>

        {{-- Evidence 2 identities side-by-side --}}
        <section class="td-panel" aria-labelledby="evidence-heading">
            <div class="td-panel-head">
                <div>
                    <h2 id="evidence-heading">Evidence dua identitas</h2>
                    <p>Judul dan cuplikan ditampilkan sebagai teks tersanitasi dari evidence tersimpan.</p>
                </div>
            </div>
            @if ($observations !== [])
                <div class="grid gap-4 lg:grid-cols-2">
                    @foreach ($observations as $observation)
                        <article class="space-y-3 rounded-xl border border-zinc-300/80 p-4 dark:border-zinc-700" aria-labelledby="observation-{{ $loop->index }}-heading">
                            <div class="flex items-center justify-between gap-2">
                                <h3 id="observation-{{ $loop->index }}-heading" class="m-0 font-mono text-sm font-bold">{{ $observation['identity'] }}</h3>
                                <span class="td-pill {{ $observation['analysis_status'] === 'suspicious_content' ? 'is-danger' : ($observation['analysis_status'] === 'no_signal' ? 'is-ok' : 'is-warn') }}">
                                    {{ $observation['analysis_status'] ?? 'Belum dianalisis' }}
                                </span>
                            </div>
                            <dl class="td-tls-grid">
                                <div class="td-tls-cell sm:col-span-2"><dt>URL diminta</dt><dd class="break-all font-mono text-xs">{{ $observation['requested_url'] }}</dd></div>
                                <div class="td-tls-cell"><dt>Waktu</dt><dd class="font-mono text-xs">{{ $observation['request_time'] ?? 'Tidak tersedia' }}</dd></div>
                                <div class="td-tls-cell"><dt>HTTP status · Durasi</dt><dd class="font-mono text-xs">{{ $observation['response_status'] ?? 'Tidak tersedia' }} · {{ $observation['duration_ms'] !== null ? $observation['duration_ms'].' ms' : 'Tidak tersedia' }}</dd></div>
                                <div class="td-tls-cell"><dt>Error</dt><dd class="font-mono text-xs">{{ $observation['error_type'] ?? 'Tidak ada' }}</dd></div>
                                <div class="td-tls-cell"><dt>Terpotong</dt><dd>{{ $observation['is_truncated'] ? 'Ya' : 'Tidak' }}</dd></div>
                            </dl>
                            <div class="space-y-1 text-xs">
                                <h4 class="m-0 font-semibold uppercase tracking-wide text-zinc-500 dark:text-zinc-400">Hasil analisis konten</h4>
                                <p class="m-0">Status: <strong>{{ $observation['analysis_status'] ?? 'Belum dianalisis' }}</strong> · Versi aturan: {{ $observation['analysis_rule_version'] ?? 'Tidak tersedia' }}</p>
                                <p class="m-0 text-zinc-600 dark:text-zinc-300">Alasan: {{ $observation['analysis_reason'] ?? 'Tidak tersedia' }}</p>
                            </div>
                            <div class="space-y-1.5 border-t border-zinc-200 pt-2.5 text-xs dark:border-zinc-700">
                                <h4 class="m-0 font-semibold uppercase tracking-wide text-zinc-500 dark:text-zinc-400">Judul</h4>
                                <p class="m-0 break-words font-medium">{{ $observation['html_title'] ?? 'Tidak tersedia' }}</p>
                                <h4 class="m-0 pt-1 font-semibold uppercase tracking-wide text-zinc-500 dark:text-zinc-400">Cuplikan</h4>
                                <p class="m-0 break-words whitespace-pre-wrap text-zinc-600 dark:text-zinc-300">{{ $observation['selected_text_snippet'] ?? 'Tidak tersedia' }}</p>
                            </div>
                        </article>
                    @endforeach
                </div>
            @else
                <div class="sch-empty" role="status">Belum ada evidence pada scan ini.</div>
            @endif
        </section>

        {{-- Findings & Operator Review --}}
        <section class="td-panel" aria-labelledby="finding-heading">
            <div class="td-panel-head">
                <h2 id="finding-heading">Temuan terhubung</h2>
            </div>
            @forelse ($occurrences as $occurrence)
                <article class="space-y-3 rounded-xl border border-zinc-300/80 p-4 dark:border-zinc-700">
                    <p class="m-0 text-sm">Kategori: <strong>{{ $occurrence['category'] ?? 'Tidak tersedia' }}</strong> · Review: <strong>{{ $occurrence['review_status'] ?? 'Tidak tersedia' }}</strong> · Severity: {{ $occurrence['severity'] ?? 'Tidak tersedia' }}</p>
                    <p class="m-0 break-words text-sm">{{ $occurrence['evidence_snippet'] ?? 'Tidak tersedia' }}</p>
                    @if ($occurrence['finding_id'])
                        <div class="space-y-3 border-t border-zinc-200 pt-3 dark:border-zinc-700">
                            <h3 class="m-0 text-sm font-semibold">Review petugas</h3>
                            @if (session('status'))
                                <p role="status" class="rounded border border-emerald-500/50 bg-emerald-500/10 p-2 text-sm">{{ session('status') }}</p>
                            @endif
                            @error('review')
                                <p role="alert" class="rounded border border-red-500/50 bg-red-500/10 p-2 text-sm text-red-700 dark:text-red-300">{{ $message }}</p>
                            @enderror
                            <form method="POST" action="{{ route('findings.review', $occurrence['finding_id']) }}" class="space-y-3">
                                @csrf
                                <div>
                                    <label for="review-status-{{ $loop->index }}" class="block text-sm font-medium">Status berikutnya</label>
                                    <select id="review-status-{{ $loop->index }}" name="to_status" class="mt-1 rounded border border-zinc-400 bg-transparent p-2 text-sm">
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
                                    <label for="review-note-{{ $loop->index }}" class="block text-sm font-medium">Alasan wajib</label>
                                    <textarea id="review-note-{{ $loop->index }}" name="note" required maxlength="2000" rows="3" class="mt-1 w-full rounded border border-zinc-400 bg-transparent p-2 text-sm"></textarea>
                                </div>
                                <button type="submit" class="rounded border border-zinc-400 px-4 py-2 text-sm font-medium focus-visible:outline-2 focus-visible:outline-offset-2">Simpan review</button>
                            </form>
                            @if ($occurrence['review_events'])
                                <ol class="space-y-2 p-0 list-none" aria-label="Riwayat review">
                                    @foreach ($occurrence['review_events'] as $event)
                                        <li class="rounded border border-zinc-200 p-2.5 text-xs dark:border-zinc-700">
                                            <p class="m-0 font-mono">{{ $event['from_status'] }} → {{ $event['to_status'] }} · {{ $event['actor_identifier'] }} · {{ $event['created_at'] }}</p>
                                            <p class="mt-1 mb-0 whitespace-pre-wrap break-words">{{ $event['note'] }}</p>
                                        </li>
                                    @endforeach
                                </ol>
                            @else
                                <p role="status" class="m-0 text-xs text-zinc-500 dark:text-zinc-400">Belum ada riwayat review; finding lama tidak diberi event historis otomatis.</p>
                            @endif
                        </div>
                    @endif
                </article>
            @empty
                <div class="sch-empty" role="status">Tidak ada temuan terhubung pada scan ini.</div>
            @endforelse
        </section>
    </div>
</x-layouts::app>
