@extends('wiki::layout')

@section('title', __('wiki::wiki.index.title'))

@section('content')
    <div class="wiki-head">
        <h1>{{ __('wiki::wiki.index.title') }}</h1>
        <span class="wiki-muted">{{ trans_choice('wiki::wiki.index.count', $pages->total(), ['count' => number_format($pages->total())]) }}</span>
    </div>

    @if ($pages->isEmpty())
        <p>{{ __('wiki::wiki.index.empty') }}
            @if ($canEdit)
                <a href="{{ route('wiki.create', ['title' => \Illuminate\Support\Str::ucfirst(config('wiki.home'))]) }}">{{ __('wiki::wiki.index.write_first') }}</a>
            @endif
        </p>
    @else
        <ul class="wiki-list">
            @foreach ($pages as $page)
                <li>
                    <a href="{{ route('wiki.show', $page) }}">{{ $page->title }}</a>
                    <small>{{ __('wiki::wiki.index.edited', ['when' => $page->updated_at->diffForHumans()]) }}</small>
                </li>
            @endforeach
        </ul>

        {{ $pages->links() }}
    @endif
@endsection
