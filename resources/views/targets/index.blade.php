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
                    @php $pageCount = $target->registeredPageCount(); @endphp
                    <li>
                        <a class="registry-card" href="{{ route('targets.show', $target) }}">
                            <div class="registry-main">
                                <div class="registry-head">
                                    <strong class="registry-title">{{ $target->displayName() }}</strong>
                                    <x-target-state :active="$target->is_active" />
                                </div>
                                <div class="registry-meta">
                                    <span class="registry-host">{{ $target->host }}</span>
                                    <span>Halaman utama: <code>{{ $target->normalizedPath() }}</code></span>
                                    <span>{{ $pageCount }} halaman terdaftar</span>
                                </div>
                            </div>
                            <span class="registry-link">Detail target →</span>
                        </a>
                    </li>
                @endforeach
            </ul>
        @endif
    </div>
</x-layouts::app>
