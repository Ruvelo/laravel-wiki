@extends('wiki::layout')

@section('title', $space->name)

@section('content')
    <div class="wiki-head">
        <h1>{{ $space->name }}</h1>
        <div class="wiki-actions">
            @if ($canCreateHere)
                <a href="{{ route('wiki.create', ['space' => $space->slug]) }}">{{ __('wiki::wiki.space.new_page') }}</a>
            @endif
            @if ($canAdminSpace)
                <a href="{{ route('wiki.access.space', $space) }}">{{ __('wiki::wiki.space.access') }}</a>
            @endif
        </div>
    </div>

    @if ($space->description)
        <p class="wiki-muted">{{ $space->description }}</p>
    @endif

    @if ($pages->isEmpty())
        <p>{{ __('wiki::wiki.space.empty') }}</p>
    @else
        <ul class="wiki-list">
            @foreach ($pages as $page)
                <li>
                    <a href="{{ route('wiki.show', $page) }}">{{ $page->title }}</a>
                    @if ($page->visibility) <span class="wiki-badge">{{ $page->visibility === 'members' ? __('wiki::wiki.visibility.members_only') : __('wiki::wiki.visibility.private_badge') }}</span> @endif
                    <small>{{ __('wiki::wiki.index.edited', ['when' => $page->updated_at->diffForHumans()]) }}</small>
                </li>
            @endforeach
        </ul>

        {{ $pages->links() }}
    @endif
@endsection
