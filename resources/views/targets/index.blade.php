<x-layouts::app title="Target">
    <div class="space-y-6 p-4">
        <div class="section-banner">
            <div><p class="kicker">Inventaris · {{ $totalTargetCount }} target</p><h1>Target</h1></div>
            <a class="action" href="{{ route('targets.create') }}">+ Tambah target</a>
        </div>
        @if (session('status')) <p role="status">{{ session('status') }}</p> @endif
        @include('targets.partials.public-session-panel')

        <div class="targets-workspace" data-targets-filter data-all-loaded="{{ ($selectedCategory === null && $searchQuery === '') ? '1' : '0' }}" data-total-count="{{ $totalTargetCount }}">
            <aside class="targets-sidebar" aria-label="Filter kategori Layanan Publik">
                <p class="targets-sidebar-head">Kategori Layanan Publik</p>
                <a @class(['targets-cat-link', 'is-selected' => $selectedCategory === null])
                   href="{{ route('targets.index', $searchQuery !== '' ? ['q' => $searchQuery] : []) }}"
                   data-filter-cat="all"
                   data-cat-label="Semua Kategori"
                   data-cat-color="#ceed93"
                   style="--cat-color: #ceed93">
                    <span class="cat-swatch" style="background: #ceed93" aria-hidden="true"></span>
                    <span>Semua Kategori</span>
                    <span class="targets-cat-count">{{ $totalTargetCount }}</span>
                </a>
                @foreach ($categorySidebar as $cat)
                    @php
                        $params = ['category' => $cat['key']];
                        if ($searchQuery !== '') {
                            $params['q'] = $searchQuery;
                        }
                    @endphp
                    <a @class(['targets-cat-link', 'is-zero' => $cat['count'] === 0, 'is-selected' => $selectedCategory === $cat['key']])
                       href="{{ route('targets.index', $params) }}"
                       data-filter-cat="{{ $cat['key'] }}"
                       data-cat-label="{{ $cat['label'] }}"
                       data-cat-color="{{ $cat['color'] }}"
                       style="--cat-color: {{ $cat['color'] }}">
                        <span class="cat-swatch" style="background: {{ $cat['color'] }}" aria-hidden="true"></span>
                        <span>{{ $cat['label'] }}</span>
                        <span class="targets-cat-count">{{ $cat['count'] }}</span>
                    </a>
                @endforeach
            </aside>

            <div class="targets-content">
                <div class="targets-content-head">
                    <div class="targets-content-title">
                        <span class="cat-dot" data-active-cat-dot style="background: {{ $selectedCategoryMeta['color'] }}" aria-hidden="true"></span>
                        <div>
                            <h2 data-active-cat-title>{{ $selectedCategoryMeta['label'] }}</h2>
                            <p data-active-cat-count>{{ $targets->count() }} subdomain terdaftar</p>
                        </div>
                    </div>
                    <form method="GET" action="{{ route('targets.index') }}" class="targets-search-form" role="search">
                        @if ($selectedCategory !== null)
                            <input type="hidden" name="category" value="{{ $selectedCategory }}">
                        @endif
                        <input type="search" name="q" value="{{ $searchQuery }}" placeholder="Cari nama atau subdomain..."
                               data-targets-search aria-label="Cari target" class="rounded border border-zinc-400 px-3 py-1.5 text-sm">
                        <a class="text-sm underline @if ($searchQuery === '') hidden @endif" data-targets-reset href="{{ route('targets.index', $selectedCategory !== null ? ['category' => $selectedCategory] : []) }}">Reset</a>
                    </form>
                </div>

                <p class="targets-empty @if ($targets->isNotEmpty()) hidden @endif" data-targets-empty role="status">
                    @if ($totalTargetCount === 0)
                        Belum ada target.
                    @elseif ($searchQuery !== '')
                        Tidak ada subdomain yang cocok dengan pencarian "{{ $searchQuery }}".
                    @else
                        Belum ada subdomain terdaftar pada kategori {{ $selectedCategoryMeta['label'] }}.
                    @endif
                </p>

                @if ($targets->isNotEmpty())
                    <ul class="registry registry-2col" data-targets-list>
                        @foreach ($targets as $target)
                            @php
                                $pages = $target->registeredPages();
                                $pageCount = count($pages);
                                $visiblePages = array_slice($pages, 0, 4);
                                $hiddenCount = $pageCount - count($visiblePages);
                                $catMeta = $target->serviceCategoryMeta();
                            @endphp
                            <li data-target-item data-target-cat="{{ $catMeta['key'] }}" data-target-text="{{ strtolower($target->displayName().' '.$target->host) }}">
                                <a class="registry-card" href="{{ route('targets.show', $target) }}" style="--cat-color: {{ $catMeta['color'] }}">
                                    <div class="registry-head">
                                        <strong class="registry-title">{{ $target->displayName() }}</strong>
                                        <x-target-state :active="$target->is_active" />
                                    </div>
                                    <span class="registry-host">{{ $target->host }}</span>
                                    @if ($selectedCategory === null)
                                        <div class="registry-cat-badge" data-target-cat-badge>
                                            <span class="cat-dot" style="background: {{ $catMeta['color'] }}" aria-hidden="true"></span>
                                            <span>{{ $catMeta['label'] }}</span>
                                        </div>
                                    @endif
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
        </div>
    </div>
</x-layouts::app>
