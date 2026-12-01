<x-layouts::app title="Riwayat scan">
    <div class="space-y-6 p-4" aria-labelledby="scan-history-heading">
        <div class="flex flex-wrap items-center justify-between gap-4">
            <div>
                <h1 id="scan-history-heading" class="text-2xl font-semibold">Riwayat scan</h1>
                <p class="mt-1 text-sm text-zinc-600 dark:text-zinc-300">Status lifecycle dan hasil analisis dapat berbeda.</p>
            </div>
            <a class="rounded border border-zinc-400 px-3 py-2 underline focus-visible:outline-2 focus-visible:outline-offset-2" href="{{ route('targets.index') }}">Daftar target</a>
        </div>

        <p id="scan-history-loading" class="sr-only" aria-live="polite">Memuat riwayat scan...</p>
        @if ($errorMessage)
            <p class="rounded border border-red-400 p-4" role="alert">{{ $errorMessage }}</p>
        @elseif ($scans->isEmpty())
            <p class="rounded border border-zinc-300 p-4" role="status">Belum ada riwayat scan.</p>
        @else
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
                                <td class="px-4 py-3">{{ $item['target_host'] }}</td>
                                <td class="px-4 py-3">{{ $item['trigger'] }}</td>
                                <td class="px-4 py-3">{{ $item['status'] }}</td>
                                <td class="px-4 py-3">{{ $item['started_at'] ?? 'Belum dimulai' }}</td>
                                <td class="px-4 py-3"><a class="underline focus-visible:outline-2 focus-visible:outline-offset-2" href="{{ route('scans.show', $item['id']) }}">Lihat evidence</a></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>
</x-layouts::app>
