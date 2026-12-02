@extends('wiki::layout')

@section('title', 'Spaces')

@section('content')
    <div class="wiki-head">
        <h1>Spaces</h1>
    </div>

    <ul class="wiki-list">
        @foreach ($spaces as $space)
            <li>
                <a href="{{ route('wiki.spaces.show', $space) }}">{{ $space->name }}</a>
                @if ($space->visibility !== 'public') <span class="wiki-badge">{{ $space->visibility === 'members' ? 'Members only' : 'Private' }}</span> @endif
                <small>{{ number_format($space->pages_count) }} {{ \Illuminate\Support\Str::plural('page', $space->pages_count) }}</small>
                @if ($space->description)
                    <span class="wiki-snippet">{{ $space->description }}</span>
                @endif
            </li>
        @endforeach
    </ul>

    @if ($canCreateSpaces)
        <h2>New space</h2>
        <form method="post" action="{{ route('wiki.spaces.store') }}">
            @csrf
            <label for="wiki-space-name">Name</label>
            <input id="wiki-space-name" type="text" name="name" value="{{ old('name') }}" required maxlength="255">
            @error('name') <p class="wiki-error">{{ $message }}</p> @enderror

            <label for="wiki-space-description">Description <span class="wiki-muted">(optional)</span></label>
            <input id="wiki-space-description" type="text" name="description" value="{{ old('description') }}" maxlength="255">

            <label for="wiki-space-visibility">Who can see it</label>
            <select id="wiki-space-visibility" name="visibility">
                <option value="public">Everyone</option>
                <option value="members">Signed-in users</option>
                <option value="private">Only people given access</option>
            </select>

            <div class="wiki-row"><button type="submit">Create space</button></div>
        </form>
    @endif
@endsection
