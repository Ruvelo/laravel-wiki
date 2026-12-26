@extends('wiki::layout')

@section('title', __('wiki::wiki.revision.title', ['page' => $page->title, 'id' => $revision->id]))

@section('content')
    <div class="wiki-head">
        <h1><a href="{{ route('wiki.show', $page) }}">{{ $page->title }}</a> · #{{ $revision->id }}</h1>
        <div class="wiki-actions">
            <a href="{{ route('wiki.history', $page) }}">{{ __('wiki::wiki.revision.all') }}</a>
        </div>
    </div>

    <p class="wiki-meta">
        {{ $revision->authorName() ?? __('wiki::wiki.history.someone') }}, {{ $revision->created_at->toDayDateTimeString() }}
        @if ($revision->summary) · {{ $revision->summary }} @endif
        @if ($isCurrent) · <strong>{{ __('wiki::wiki.revision.current') }}</strong> @endif
    </p>

    @if ($canEditPage && ! $isCurrent)
        <form method="post" action="{{ route('wiki.restore', [$page, $revision]) }}">
            @csrf
            <button type="submit">{{ __('wiki::wiki.revision.restore') }}</button>
        </form>
    @endif

    <h2>
        {{ $previous ? __('wiki::wiki.revision.changes_since', ['id' => $previous->id]) : __('wiki::wiki.revision.first') }}
        <small class="wiki-muted wiki-diff-stats">
            <span class="wiki-add">+{{ $stats['added'] }}</span> <span class="wiki-del">−{{ $stats['removed'] }}</span>
        </small>
    </h2>

    @if ($previous && $previous->title !== $revision->title)
        <p>{{ __('wiki::wiki.revision.renamed', ['from' => $previous->title, 'to' => $revision->title]) }}</p>
    @endif

    @if ($stats['added'] + $stats['removed'] === 0)
        <p class="wiki-muted">{{ __('wiki::wiki.revision.unchanged') }}</p>
    @else
        <div class="wiki-diff" role="table" aria-label="{{ __('wiki::wiki.revision.line_changes') }}">
            @foreach ($diff as [$op, $line])
                @if ($op === '…')
                    <div class="skip">{{ trans_choice('wiki::wiki.revision.unchanged_lines', $line) }}</div>
                @else
                    <div class="{{ ['+' => 'add', '-' => 'del', ' ' => 'eq'][$op] }}">{{ $op }} {{ $line }}</div>
                @endif
            @endforeach
        </div>
    @endif
@endsection
