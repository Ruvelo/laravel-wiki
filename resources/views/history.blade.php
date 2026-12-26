@extends('wiki::layout')

@section('title', __('wiki::wiki.history.title', ['title' => $page->title]))

@section('content')
    <div class="wiki-head">
        <h1>{{ __('wiki::wiki.history.heading') }} <a href="{{ route('wiki.show', $page) }}">{{ $page->title }}</a></h1>
    </div>

    <ul class="wiki-list">
        @foreach ($revisions as $revision)
            <li>
                <span>
                    <a href="{{ route('wiki.revision', [$page, $revision]) }}">#{{ $revision->id }}</a>
                    {{ $revision->summary ?: '—' }}
                    @if ($loop->first && $revisions->onFirstPage())
                        <small>{{ __('wiki::wiki.history.current') }}</small>
                    @endif
                </span>
                <small>
                    {{ $revision->authorName() ?? __('wiki::wiki.history.someone') }},
                    <time datetime="{{ $revision->created_at->toIso8601String() }}" title="{{ $revision->created_at->toDayDateTimeString() }}">{{ $revision->created_at->diffForHumans() }}</time>
                </small>
            </li>
        @endforeach
    </ul>

    {{ $revisions->links() }}
@endsection
