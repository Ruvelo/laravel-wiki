{{--
    Every page extends this. Without a layout of yours (WIKI_LAYOUT or
    RUVELO_LAYOUT) the wiki is a page of its own; with one, it sits inside
    that layout's `section`, under your header, in your colours.
--}}
@if ($wikiLayout = config('wiki.layout.view'))
    @if ($wikiHead = config('wiki.layout.head_section'))
        @section($wikiHead)
            {!! View::yieldContent($wikiHead) !!}
            @include('wiki::partials.styles', ['embedded' => true])
            @stack('wiki-head')
        @overwrite
    @endif
    {{-- The page's own `content` is printed in the wiki's frame first, so your section may be called `content` too. --}}
    @section(config('wiki.layout.section', 'content'))
        <div class="ruvelo-wiki ruvelo-wiki--embedded">
            @unless ($wikiHead)
                @include('wiki::partials.styles', ['embedded' => true])
                @stack('wiki-head')
            @endunless
            @include('wiki::partials.chrome')
        </div>
    @overwrite
@endif
@extends($wikiLayout ?: 'wiki::standalone')
