<x-layouts::app title="Target">
    <div class="space-y-6 p-4">
        <div class="flex flex-wrap items-center justify-between gap-4">
            <h1 class="text-2xl font-semibold">Target</h1>
            <a class="underline" href="{{ route('targets.create') }}">Tambah target</a>
        </div>
        @if ($targets->isEmpty())
            <p>Belum ada target.</p>
        @else
            <ul class="space-y-3">
                @foreach ($targets as $target)
                    <li class="rounded border border-zinc-400 p-4">
                        <a class="underline" href="{{ route('targets.show', $target) }}">{{ $target->host }}</a>
                        <span> - {{ $target->is_active ? 'Aktif' : 'Nonaktif' }}</span>
                        @if ($target->label)<p>{{ $target->label }}</p>@endif
                    </li>
                @endforeach
            </ul>
        @endif
    </div>
</x-layouts::app>
