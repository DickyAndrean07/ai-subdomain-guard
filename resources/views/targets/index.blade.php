<x-layouts::app title="Target">
    <div class="space-y-6 p-4">
        <div class="section-banner">
            <div><p class="kicker">Inventaris · {{ $targets->count() }} target</p><h1>Target</h1></div>
            <a class="action" href="{{ route('targets.create') }}">+ Tambah target</a>
        </div>
        @if (session('status')) <p role="status">{{ session('status') }}</p> @endif
        @include('targets.partials.public-session-panel')
        @if ($targets->isEmpty())
            <p>Belum ada target.</p>
        @else
            <ul class="registry">
                @foreach ($targets as $target)
                    <li><a href="{{ route('targets.show', $target) }}">
                        <x-target-state :active="$target->is_active" />
                        <strong>{{ $target->host }}</strong>
                        @if ($target->normalizedPath() !== '/')<code>{{ $target->normalizedPath() }}</code>@endif
                        @if ($target->label)<span>{{ $target->label }}</span>@endif
                        <span class="registry-link">Detail target →</span>
                    </a></li>
                @endforeach
            </ul>
        @endif
    </div>
</x-layouts::app>
