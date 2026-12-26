@extends('wiki::layout')

@section('title', $title)

@section('content')
    <div class="wiki-head">
        <h1>{{ $title }}</h1>
    </div>

    <p>{{ __('wiki::wiki.missing.none') }}</p>

    @if ($canEdit && ($canCreate ?? true))
        <p><a class="wiki-btn" href="{{ route('wiki.create', ['title' => $title]) }}">{{ __('wiki::wiki.missing.create', ['title' => $title]) }}</a></p>
    @endif

    <p class="wiki-muted">
        {!! __('wiki::wiki.missing.or_search', ['search' => e(route('wiki.search', ['q' => $title, 'all' => 1])), 'title' => e($title), 'index' => e(route('wiki.index'))]) !!}
    </p>
@endsection
