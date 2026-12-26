@extends('wiki::layout')

@section('title', $query === '' ? __('wiki::wiki.search.title') : __('wiki::wiki.search.title_for', ['query' => $query]))

@section('content')
    <div class="wiki-head">
        <h1>{{ $query === '' ? __('wiki::wiki.search.title') : __('wiki::wiki.search.results_for', ['query' => $query]) }}</h1>
    </div>

    @if ($pages === null)
        <p class="wiki-muted">{{ __('wiki::wiki.search.type') }}</p>
    @elseif ($pages->isEmpty())
        <p>{{ __('wiki::wiki.search.nothing') }}
            @if ($canEdit)
                <a href="{{ route('wiki.create', ['title' => $query]) }}">{{ __('wiki::wiki.search.create', ['query' => $query]) }}</a>
            @endif
        </p>
    @else
        <ul class="wiki-list">
            @foreach ($pages as $page)
                <li>
                    <a href="{{ route('wiki.show', $page) }}">{{ $page->title }}</a>
                    <small>{{ __('wiki::wiki.index.edited', ['when' => $page->updated_at->diffForHumans()]) }}</small>
                    @if ($snippet = \Illuminate\Support\Str::excerpt($page->plainText(), $query, ['radius' => 90]))
                        {{-- Split on the raw query, then escape each piece: highlighting after escaping would mark text inside entities ("&amp;" for "amp"). --}}
                        <span class="wiki-snippet">{!! collect(preg_split('/('.preg_quote($query, '/').')/iu', $snippet, -1, PREG_SPLIT_DELIM_CAPTURE) ?: [$snippet])->map(fn (string $part, int $i): string => $i % 2 === 1 ? '<mark>'.e($part).'</mark>' : e($part))->implode('') !!}</span>
                    @endif
                </li>
            @endforeach
        </ul>

        {{ $pages->links() }}
    @endif
@endsection
