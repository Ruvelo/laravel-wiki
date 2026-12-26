@extends('wiki::layout')

@section('title', __('wiki::wiki.space.title'))

@section('content')
    <div class="wiki-head">
        <h1>{{ __('wiki::wiki.space.title') }}</h1>
    </div>

    <ul class="wiki-list">
        @foreach ($spaces as $space)
            <li>
                <a href="{{ route('wiki.spaces.show', $space) }}">{{ $space->name }}</a>
                @if ($space->visibility !== 'public') <span class="wiki-badge">{{ $space->visibility === 'members' ? __('wiki::wiki.visibility.members_only') : __('wiki::wiki.visibility.private_badge') }}</span> @endif
                <small>{{ trans_choice('wiki::wiki.index.count', $space->pages_count, ['count' => number_format($space->pages_count)]) }}</small>
                @if ($space->description)
                    <span class="wiki-snippet">{{ $space->description }}</span>
                @endif
            </li>
        @endforeach
    </ul>

    @if ($canCreateSpaces)
        <h2>{{ __('wiki::wiki.space.new') }}</h2>
        <form method="post" action="{{ route('wiki.spaces.store') }}">
            @csrf
            <label for="wiki-space-name">{{ __('wiki::wiki.space.name') }}</label>
            <input id="wiki-space-name" type="text" name="name" value="{{ old('name') }}" required maxlength="255">
            @error('name') <p class="wiki-error">{{ $message }}</p> @enderror

            <label for="wiki-space-description">{{ __('wiki::wiki.space.description') }} <span class="wiki-muted">{{ __('wiki::wiki.edit.optional') }}</span></label>
            <input id="wiki-space-description" type="text" name="description" value="{{ old('description') }}" maxlength="255">

            <label for="wiki-space-visibility">{{ __('wiki::wiki.space.who_can_see') }}</label>
            <select id="wiki-space-visibility" name="visibility">
                <option value="public">{{ __('wiki::wiki.space.everyone') }}</option>
                <option value="members">{{ __('wiki::wiki.space.members') }}</option>
                <option value="private">{{ __('wiki::wiki.space.private') }}</option>
            </select>

            <div class="wiki-row"><button type="submit">{{ __('wiki::wiki.space.create') }}</button></div>
        </form>
    @endif
@endsection
