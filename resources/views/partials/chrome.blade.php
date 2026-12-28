<header class="wiki-bar">
    <a class="wiki-brand" href="{{ route('wiki.home') }}"><span class="wiki-mark" aria-hidden="true">{{ mb_strtoupper(mb_substr(config('wiki.name'), 0, 1)) }}</span>{{ config('wiki.name') }}</a>
    <form class="wiki-search" action="{{ route('wiki.search') }}" method="get" role="search">
        <input type="search" name="q" value="{{ request()->routeIs('wiki.search') ? request('q') : '' }}" placeholder="{{ __('wiki::wiki.layout.search') }}" aria-label="{{ __('wiki::wiki.layout.search_label') }}">
    </form>
    <nav>
        @if (($spaceList = $spaceMenu())->count() > 1)
            <details class="wiki-spaces">
                <summary>{{ __('wiki::wiki.layout.spaces') }}</summary>
                <ul>
                    @foreach ($spaceList as $item)
                        <li><a href="{{ route('wiki.spaces.show', $item) }}">{{ $item->name }}</a>@if ($item->visibility !== 'public') <small>{{ __('wiki::wiki.visibility.'.$item->visibility) }}</small>@endif</li>
                    @endforeach
                    <li><a href="{{ route('wiki.spaces.index') }}">{{ __('wiki::wiki.layout.all_spaces') }}</a></li>
                </ul>
            </details>
        @endif
        @if ($canAsk)
            <a href="{{ route('wiki.ask') }}">{{ __('wiki::wiki.layout.ask') }}</a>
        @endif
        <a href="{{ route('wiki.index') }}">{{ __('wiki::wiki.layout.all_pages') }}</a>
        <a href="{{ route('wiki.recent') }}">{{ __('wiki::wiki.layout.recent') }}</a>
        @if ($canEdit)
            <a class="wiki-btn" href="{{ route('wiki.create') }}">{{ __('wiki::wiki.layout.new_page') }}</a>
        @endif
    </nav>
</header>

<div class="wiki-shell @hasSection('wide') wiki-shell--wide @endif">
    @unless (View::hasSection('wide'))
        <aside class="wiki-sidebar">
            <details class="wiki-menu" open>
                <summary>{{ __('wiki::wiki.layout.menu') }}</summary>
                <nav class="wiki-menu-links" aria-label="{{ __('wiki::wiki.layout.menu_label') }}">
                    {!! $sidebar() !!}
                </nav>
                @if ($canEdit && \Ruvelo\Wiki\Support\Navigation::sidebarSlug())
                    <a class="wiki-menu-edit" href="{{ route('wiki.show', \Ruvelo\Wiki\Support\Navigation::sidebarSlug()) }}">{{ __('wiki::wiki.layout.edit_menu') }}</a>
                @endif
            </details>
        </aside>
    @endunless

    <main class="wiki-main">
        @if (session('wiki.status'))
            <p class="wiki-flash" role="status">{{ session('wiki.status') }}</p>
        @endif

        @yield('content')

        <footer class="wiki-foot">{!! __('wiki::wiki.layout.powered_by') !!}</footer>
    </main>

    @hasSection('outline')
        <aside class="wiki-outline" aria-label="{{ __('wiki::wiki.layout.on_this_page') }}">
            @yield('outline')
        </aside>
    @endif
</div>

<script @if (\Illuminate\Support\Facades\Vite::cspNonce()) nonce="{{ \Illuminate\Support\Facades\Vite::cspNonce() }}" @endif>
    // On small screens the menu starts folded so the page comes first.
    if (matchMedia('(max-width: 63.99rem)').matches) document.querySelector('.wiki-menu')?.removeAttribute('open');
</script>
