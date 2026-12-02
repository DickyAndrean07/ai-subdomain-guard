<x-layouts::app title="Laporan scan">
    <div class="mx-auto max-w-7xl space-y-6 p-6">
        <div class="report-banner">
            <h1 class="text-2xl font-semibold">Laporan scan</h1>
            <p class="text-sm text-zinc-600">Ringkasan fixture berdasarkan data tersimpan. Ini bukan klaim pemeriksaan publik.</p>
        </div>

        @if ($errors->has('report'))
            <div role="alert" class="rounded border border-red-300 bg-red-50 p-3 text-red-800">{{ $errors->first('report') }}</div>
        @endif

        <form method="GET" action="{{ route('reports.index') }}" class="grid gap-4 rounded border p-4 md:grid-cols-3">
            <label>Mulai WIB<input name="from" type="date" value="{{ $filter->fromLocal }}" required class="mt-1 block w-full rounded border p-2"></label>
            <label>Sampai WIB<input name="to" type="date" value="{{ $filter->toLocal }}" required class="mt-1 block w-full rounded border p-2"></label>
            <label>Target ID<input name="target_id" type="number" value="{{ $filter->targetIds[0] ?? '' }}" class="mt-1 block w-full rounded border p-2"></label>
            <label>Kategori<input name="category" value="{{ $filter->category ?? '' }}" class="mt-1 block w-full rounded border p-2"></label>
            <label>Status review<select name="review_status" class="mt-1 block w-full rounded border p-2"><option value="">Semua</option>@foreach (['needs_review', 'confirmed', 'dismissed', 'resolved'] as $status)<option value="{{ $status }}" @selected($filter->reviewStatus === $status)>{{ $status }}</option>@endforeach</select></label>
            <div class="flex items-end gap-2"><button class="rounded bg-zinc-900 px-4 py-2 text-white" type="submit">Terapkan</button><a class="rounded border px-4 py-2" href="{{ route('reports.pdf', request()->query()) }}">Unduh PDF</a></div>
        </form>
        <p class="text-sm text-zinc-600">Filter aktif: target {{ $filter->targetIds === [] ? 'semua' : implode(', ', $filter->targetIds) }}, kategori {{ $filter->category ?? 'semua' }}, status {{ $filter->reviewStatus ?? 'semua' }}, periode {{ $filter->fromLocal }}–{{ $filter->toLocal }} WIB. Batas layar: 50 findings/halaman dan 100 occurrences/halaman.</p>

        <section aria-labelledby="metrics-heading" class="grid gap-3 sm:grid-cols-2 lg:grid-cols-5">
            <h2 id="metrics-heading" class="sr-only">Metrik laporan</h2>
            @foreach ([['Total scan', 'scans'], ['Scan dengan finding cocok', 'matching_scans'], ['Temuan baru', 'new_findings'], ['Occurrence', 'occurrences'], ['Evidence terhubung', 'evidence']] as [$label, $key])
                <div class="rounded border p-4"><dt class="text-sm text-zinc-600">{{ $label }}</dt><dd class="text-2xl font-semibold">{{ $dataset['metrics'][$key] }}</dd></div>
            @endforeach
        </section>

        @if ($dataset['metrics']['new_findings'] === 0 && $dataset['metrics']['occurrences'] === 0)
            <p class="rounded border border-dashed p-6 text-zinc-600">Tidak ada data untuk filter ini.</p>
        @else
            <section class="rounded border p-4"><h2 class="mb-3 text-lg font-semibold">Temuan baru</h2><p class="mb-2 text-sm text-zinc-600">Menampilkan halaman {{ $findingsPage->currentPage() }} dari {{ $findingsPage->lastPage() }}; total cocok {{ $findingsPage->total() }}.</p><div class="overflow-x-auto"><table class="w-full text-left text-sm"><thead><tr><th>ID</th><th>Target</th><th>Kategori</th><th>Severity</th><th>Review</th><th>First seen UTC</th></tr></thead><tbody>@foreach ($findingsPage as $finding)<tr class="border-t"><td>{{ $finding->id }}</td><td>{{ $finding->target?->host ?? 'Tidak tersedia' }}</td><td>{{ $finding->category }}</td><td>{{ $finding->severity }}</td><td>{{ $finding->review_status }}</td><td>{{ $finding->first_seen_at?->utc()->toIso8601String() }}</td></tr>@endforeach</tbody></table></div>{{ $findingsPage->withQueryString()->links() }}</section>
            <section class="rounded border p-4"><h2 class="mb-3 text-lg font-semibold">Occurrence dan evidence</h2><p class="mb-2 text-sm text-zinc-600">Menampilkan halaman {{ $occurrencesPage->currentPage() }} dari {{ $occurrencesPage->lastPage() }}; total cocok {{ $occurrencesPage->total() }}.</p><div class="overflow-x-auto"><table class="w-full text-left text-sm"><thead><tr><th>Finding</th><th>Scan</th><th>Observation</th><th>Evidence</th></tr></thead><tbody>@foreach ($occurrencesPage as $occurrence)<tr class="border-t align-top"><td>{{ $occurrence->finding_id }}</td><td>{{ $occurrence->scan_id }}</td><td>{{ $occurrence->observation?->identity ?? 'Tidak terhubung' }}</td><td>{{ $occurrence->observation?->selected_text_snippet ?? 'Tidak tersedia' }}</td></tr>@endforeach</tbody></table></div>{{ $occurrencesPage->withQueryString()->links() }}</section>
        @endif
    </div>
</x-layouts::app>
