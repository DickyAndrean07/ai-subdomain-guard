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
                    @php
                        $pages = $target->registeredPages();
                        $pageCount = count($pages);
                        $visiblePages = array_slice($pages, 0, 4);
                        $hiddenCount = $pageCount - count($visiblePages);
                    @endphp
                    <li>
                        <a class="registry-card" href="{{ route('targets.show', $target) }}">
                            <div class="registry-head">
                                <strong class="registry-title">{{ $target->displayName() }}</strong>
                                <x-target-state :active="$target->is_active" />
                            </div>
                            <span class="registry-host">{{ $target->host }}</span>
                            <div class="registry-pages" aria-label="Daftar halaman terdaftar">
                                @foreach ($visiblePages as $page)
                                    <code>{{ $page['path'] }}</code>
                                @endforeach
                                @if ($hiddenCount > 0)
                                    <span class="registry-more">+{{ $hiddenCount }} lainnya</span>
                                @endif
                            </div>
                            <div class="registry-foot">
                                <span class="registry-count">{{ $pageCount }} halaman terdaftar</span>
                                <span class="registry-link">Detail target →</span>
                            </div>
                        </a>
                    </li>
                @endforeach
            </ul>
        @endif
    </div>
</x-layouts::app>
