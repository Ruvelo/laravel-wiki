@extends('wiki::layout')

@section('title', $space->name)

@section('content')
    <div class="wiki-head">
        <h1>{{ $space->name }}</h1>
        <div class="wiki-actions">
            @if ($canCreateHere)
                <a href="{{ route('wiki.create', ['space' => $space->slug]) }}">New page here</a>
            @endif
            @if ($canAdminSpace)
                <a href="{{ route('wiki.access.space', $space) }}">Access</a>
            @endif
        </div>
    </div>

    @if ($space->description)
        <p class="wiki-muted">{{ $space->description }}</p>
    @endif

    @if ($pages->isEmpty())
        <p>No pages in this space yet.</p>
    @else
        <ul class="wiki-list">
            @foreach ($pages as $page)
                <li>
                    <a href="{{ route('wiki.show', $page) }}">{{ $page->title }}</a>
                    @if ($page->visibility) <span class="wiki-badge">{{ $page->visibility === 'members' ? 'Members only' : 'Private' }}</span> @endif
                    <small>edited {{ $page->updated_at->diffForHumans() }}</small>
                </li>
            @endforeach
        </ul>

        {{ $pages->links() }}
    @endif
@endsection
