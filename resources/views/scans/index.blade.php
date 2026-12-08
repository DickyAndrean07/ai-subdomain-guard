<x-layouts::app title="Riwayat scan">
    @php
        $scanPillClass = static fn (string $status): string => match ($status) {
            'completed' => 'is-ok',
            'partial' => 'is-warn',
            'failed' => 'is-danger',
            'queued', 'running' => 'is-sky',
            default => 'is-none',
        };
    @endphp

    <div class="td-page p-4" aria-labelledby="scan-history-heading">
        <div class="section-banner">
            <div>
                <p class="kicker">Log Pemeriksaan · WIB (Asia/Jakarta)</p>
                <h1 id="scan-history-heading">Riwayat scan</h1>
                <p class="mt-1 text-sm">Status lifecycle dan hasil analisis dapat berbeda.</p>
            </div>
            <div class="td-banner-actions">
                <a class="action" style="margin-top:0" href="{{ $reportShortcutUrl }}">Buka di Laporan →</a>
                <a class="td-btn-dark" href="{{ route('targets.index') }}">Daftar target</a>
            </div>
        </div>

        <form method="GET" action="{{ route('scans.index') }}" data-auto-submit="true" aria-label="Filter riwayat scan" class="td-panel">
            <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-6">
                <label class="text-sm font-medium">
                    Target
                    <select name="target_id" class="mt-1 block w-full rounded border border-zinc-400 p-2 text-sm">
                        <option value="">Semua target</option>
                        @foreach ($targets as $targetOption)
                            <option value="{{ $targetOption['id'] }}" @selected($filters['target_id'] === $targetOption['id'])>{{ $targetOption['host'] }}</option>
                        @endforeach
                    </select>
                </label>
                <label class="text-sm font-medium">
                    Status lifecycle
                    <select name="status" class="mt-1 block w-full rounded border border-zinc-400 p-2 text-sm">
                        <option value="">Semua status</option>
                        @foreach ($statuses as $statusOption)
                            <option value="{{ $statusOption }}" @selected($filters['status'] === $statusOption)>{{ $statusOption }}</option>
                        @endforeach
                    </select>
                </label>
                <label class="text-sm font-medium">
                    Pemicu
                    <select name="trigger" class="mt-1 block w-full rounded border border-zinc-400 p-2 text-sm">
                        <option value="">Semua pemicu</option>
                        @foreach ($triggers as $triggerOption)
                            <option value="{{ $triggerOption }}" @selected($filters['trigger'] === $triggerOption)>{{ $triggerOption }}</option>
                        @endforeach
                    </select>
                </label>
                <label class="text-sm font-medium">
                    Mulai WIB
                    <input name="from" type="date" value="{{ $filters['from'] ?? '' }}" class="mt-1 block w-full rounded border border-zinc-400 p-2 text-sm">
                </label>
                <label class="text-sm font-medium">
                    Sampai WIB
                    <input name="to" type="date" value="{{ $filters['to'] ?? '' }}" class="mt-1 block w-full rounded border border-zinc-400 p-2 text-sm">
                </label>
                <div class="flex items-end">
                    @if ($hasActiveFilters)
                        <a class="rounded border border-zinc-400 px-4 py-2 text-sm underline focus-visible:outline-2 focus-visible:outline-offset-2" href="{{ route('scans.index') }}">Reset</a>
                    @endif
                </div>
            </div>
            @if ($reportUnsupportedFilters !== [])
                <p class="mt-3 mb-0 text-xs text-zinc-600 dark:text-zinc-300" role="note">
                    Catatan tautan <strong>Buka di Laporan</strong>: hanya membawa filter <strong>target</strong> dan <strong>rentang tanggal WIB</strong> yang didukung Laporan. Filter berikut tetap khusus Riwayat scan dan tidak ikut terbawa: {{ implode(', ', $reportUnsupportedFilters) }}.
                </p>
            @endif
        </form>

        <p id="scan-history-loading" class="sr-only" aria-live="polite">Memuat riwayat scan...</p>
        @if ($errorMessage)
            <p class="rounded border border-red-500/50 bg-red-500/10 p-4 text-sm text-red-700 dark:text-red-300" role="alert">{{ $errorMessage }}</p>
        @elseif ($scans->isEmpty())
            <div class="sch-empty" role="status">
                {{ $hasActiveFilters ? 'Tidak ada riwayat scan yang cocok dengan filter ini.' : 'Belum ada riwayat scan.' }}
            </div>
        @else
            <section class="td-panel">
                <div class="td-panel-head">
                    <div>
                        <h2>Daftar Eksekusi</h2>
                        <p>Menampilkan {{ $scans->firstItem() }}–{{ $scans->lastItem() }} dari {{ $scans->total() }} scan.</p>
                    </div>
                </div>

                <div class="overflow-x-auto">
                    <table class="min-w-full text-left text-sm">
                        <caption class="sr-only">Daftar riwayat scan</caption>
                        <thead>
                            <tr class="border-b border-zinc-300/70 text-xs uppercase text-zinc-500 dark:border-zinc-700 dark:text-zinc-400">
                                <th scope="col">Target</th>
                                <th scope="col">Pemicu</th>
                                <th scope="col">Status lifecycle</th>
                                <th scope="col">Mulai (WIB)</th>
                                <th scope="col"><span class="sr-only">Aksi</span></th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($scans as $item)
                                <tr class="border-b border-zinc-200 last:border-0 dark:border-zinc-800">
                                    <td>
                                        <span class="font-medium">{{ $item['target_host'] }}</span>
                                        <code class="ml-1 rounded bg-zinc-500/10 px-1.5 py-0.5 text-xs text-zinc-600 dark:text-zinc-300">{{ $item['target_path'] }}</code>
                                    </td>
                                    <td><span class="td-pill is-none">{{ $item['trigger'] }}</span></td>
                                    <td><span class="td-pill {{ $scanPillClass((string) $item['status']) }}">{{ $item['status'] }}</span></td>
                                    <td class="font-mono text-xs">{{ $item['started_at'] ?? 'Belum dimulai' }}</td>
                                    <td class="text-right">
                                        <a class="font-medium underline focus-visible:outline-2 focus-visible:outline-offset-2" href="{{ route('scans.show', $item['id']) }}">Lihat evidence</a>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                <div class="mt-4">
                    {{ $scans->links() }}
                </div>
            </section>
        @endif
    </div>
</x-layouts::app>
