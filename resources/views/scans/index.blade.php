<x-layouts::app title="Riwayat scan">
    <div class="space-y-6 p-4" aria-labelledby="scan-history-heading">
        <div class="section-banner">
            <div>
                <h1 id="scan-history-heading" class="text-2xl font-semibold">Riwayat scan</h1>
                <p class="mt-1 text-sm text-zinc-600 dark:text-zinc-300">Status lifecycle dan hasil analisis dapat berbeda.</p>
            </div>
            <a class="rounded border border-zinc-400 px-3 py-2 underline focus-visible:outline-2 focus-visible:outline-offset-2" href="{{ route('targets.index') }}">Daftar target</a>
        </div>

        <form method="GET" action="{{ route('scans.index') }}" data-auto-submit="true" aria-label="Filter riwayat scan" class="grid gap-4 rounded border border-zinc-300 p-4 sm:grid-cols-2 lg:grid-cols-6 dark:border-zinc-700">
            <label class="text-sm">
                Target
                <select name="target_id" class="mt-1 block w-full rounded border border-zinc-300 p-2 dark:border-zinc-700 dark:bg-zinc-900">
                    <option value="">Semua target</option>
                    @foreach ($targets as $targetOption)
                        <option value="{{ $targetOption['id'] }}" @selected($filters['target_id'] === $targetOption['id'])>{{ $targetOption['host'] }}</option>
                    @endforeach
                </select>
            </label>
            <label class="text-sm">
                Status lifecycle
                <select name="status" class="mt-1 block w-full rounded border border-zinc-300 p-2 dark:border-zinc-700 dark:bg-zinc-900">
                    <option value="">Semua status</option>
                    @foreach ($statuses as $statusOption)
                        <option value="{{ $statusOption }}" @selected($filters['status'] === $statusOption)>{{ $statusOption }}</option>
                    @endforeach
                </select>
            </label>
            <label class="text-sm">
                Pemicu
                <select name="trigger" class="mt-1 block w-full rounded border border-zinc-300 p-2 dark:border-zinc-700 dark:bg-zinc-900">
                    <option value="">Semua pemicu</option>
                    @foreach ($triggers as $triggerOption)
                        <option value="{{ $triggerOption }}" @selected($filters['trigger'] === $triggerOption)>{{ $triggerOption }}</option>
                    @endforeach
                </select>
            </label>
            <label class="text-sm">
                Mulai WIB
                <input name="from" type="date" value="{{ $filters['from'] ?? '' }}" class="mt-1 block w-full rounded border border-zinc-300 p-2 dark:border-zinc-700 dark:bg-zinc-900">
            </label>
            <label class="text-sm">
                Sampai WIB
                <input name="to" type="date" value="{{ $filters['to'] ?? '' }}" class="mt-1 block w-full rounded border border-zinc-300 p-2 dark:border-zinc-700 dark:bg-zinc-900">
            </label>
            <div class="flex items-end">
                @if ($hasActiveFilters)
                    <a class="rounded border border-zinc-400 px-4 py-2 text-sm underline focus-visible:outline-2 focus-visible:outline-offset-2" href="{{ route('scans.index') }}">Reset</a>
                @endif
            </div>
        </form>

        <p id="scan-history-loading" class="sr-only" aria-live="polite">Memuat riwayat scan...</p>
        @if ($errorMessage)
            <p class="rounded border border-red-400 p-4" role="alert">{{ $errorMessage }}</p>
        @elseif ($scans->isEmpty())
            <p class="rounded border border-zinc-300 p-4" role="status">
                {{ $hasActiveFilters ? 'Tidak ada riwayat scan yang cocok dengan filter ini.' : 'Belum ada riwayat scan.' }}
            </p>
        @else
            <p class="text-sm text-zinc-600 dark:text-zinc-300">
                Menampilkan {{ $scans->firstItem() }}–{{ $scans->lastItem() }} dari {{ $scans->total() }} scan.
            </p>
            <div class="overflow-x-auto rounded border border-zinc-300 dark:border-zinc-700">
                <table class="min-w-full text-left text-sm">
                    <caption class="sr-only">Daftar riwayat scan</caption>
                    <thead class="border-b border-zinc-300 bg-zinc-100 dark:border-zinc-700 dark:bg-zinc-900">
                        <tr>
                            <th class="px-4 py-3" scope="col">Target</th>
                            <th class="px-4 py-3" scope="col">Pemicu</th>
                            <th class="px-4 py-3" scope="col">Status lifecycle</th>
                            <th class="px-4 py-3" scope="col">Mulai (WIB)</th>
                            <th class="px-4 py-3" scope="col"><span class="sr-only">Aksi</span></th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($scans as $item)
                            <tr class="border-b border-zinc-200 last:border-0 dark:border-zinc-800">
                                <td class="px-4 py-3">{{ $item['target_host'] }} <code class="text-xs text-zinc-600 dark:text-zinc-300">{{ $item['target_path'] }}</code></td>
                                <td class="px-4 py-3">{{ $item['trigger'] }}</td>
                                <td class="px-4 py-3">{{ $item['status'] }}</td>
                                <td class="px-4 py-3">{{ $item['started_at'] ?? 'Belum dimulai' }}</td>
                                <td class="px-4 py-3"><a class="underline focus-visible:outline-2 focus-visible:outline-offset-2" href="{{ route('scans.show', $item['id']) }}">Lihat evidence</a></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <div>
                {{ $scans->links() }}
            </div>
        @endif
    </div>
</x-layouts::app>
