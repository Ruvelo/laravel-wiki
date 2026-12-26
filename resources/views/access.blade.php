@extends('wiki::layout')

@section('title', __('wiki::wiki.access.title', ['name' => $page ? $page->title : $space->name]))

@section('content')
    <div class="wiki-head">
        <h1>{{ $page ? __('wiki::wiki.access.heading_page', ['title' => $page->title]) : __('wiki::wiki.access.heading_space', ['name' => $space->name]) }}</h1>
        <div class="wiki-actions">
            <a href="{{ $page ? route('wiki.show', $page) : route('wiki.spaces.show', $space) }}">{{ __('wiki::wiki.access.back') }}</a>
        </div>
    </div>

    <form method="post" action="{{ $page ? route('wiki.access.page.update', $page) : route('wiki.access.space.update', $space) }}">
        @csrf
        @method('put')

        @if ($page)
            <p class="wiki-muted">{!! __('wiki::wiki.access.page_in_space', ['url' => e(route('wiki.spaces.show', $space)), 'space' => e($space->name), 'visibility' => e(__('wiki::wiki.access.space_'.($space->visibility === 'public' || $space->visibility === 'members' ? $space->visibility : 'private')))]) !!}</p>

            <label for="wiki-visibility">{{ __('wiki::wiki.access.who_can_see_page') }}</label>
            <select id="wiki-visibility" name="visibility">
                <option value="inherit" @selected($page->visibility === null)>{{ __('wiki::wiki.access.as_space') }}</option>
                <option value="members" @selected($page->visibility === 'members')>{{ __('wiki::wiki.space.members') }}</option>
                <option value="private" @selected($page->visibility === 'private')>{{ __('wiki::wiki.space.private') }}</option>
            </select>
        @else
            <label for="wiki-space-name">{{ __('wiki::wiki.space.name') }}</label>
            <input id="wiki-space-name" type="text" name="name" value="{{ old('name', $space->name) }}" required maxlength="255">

            <label for="wiki-space-description">{{ __('wiki::wiki.space.description') }}</label>
            <input id="wiki-space-description" type="text" name="description" value="{{ old('description', $space->description) }}" maxlength="255">

            <label for="wiki-visibility">{{ __('wiki::wiki.space.who_can_see') }}</label>
            <select id="wiki-visibility" name="visibility">
                <option value="public" @selected($space->visibility === 'public')>{{ __('wiki::wiki.space.everyone') }}</option>
                <option value="members" @selected($space->visibility === 'members')>{{ __('wiki::wiki.space.members') }}</option>
                <option value="private" @selected($space->visibility === 'private')>{{ __('wiki::wiki.space.private') }}</option>
            </select>
        @endif
        @error('visibility') <p class="wiki-error">{{ $message }}</p> @enderror

        <h2>{{ __('wiki::wiki.access.granted') }}</h2>
        <p class="wiki-muted"><small>{{ $page ? __('wiki::wiki.access.abilities_page') : __('wiki::wiki.access.abilities_space') }}</small></p>

        @if ($grants->isEmpty())
            <p class="wiki-muted">{{ __('wiki::wiki.access.nobody') }}</p>
        @else
            <table class="wiki-table">
                <thead><tr><th>{{ __('wiki::wiki.access.who') }}</th><th>{{ __('wiki::wiki.access.can') }}</th><th>{{ __('wiki::wiki.access.remove') }}</th></tr></thead>
                <tbody>
                    @foreach ($grants as $grant)
                        <tr>
                            <td>{{ $grant->granteeLabel() }}</td>
                            <td>{{ $grant->ability }}</td>
                            <td><input type="checkbox" name="remove[]" value="{{ $grant->id }}" aria-label="{{ __('wiki::wiki.access.remove_label', ['name' => $grant->granteeLabel()]) }}"></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif

        <h3>{{ __('wiki::wiki.access.give') }}</h3>
        <div class="wiki-row">
            <select name="grantee_type" aria-label="{{ __('wiki::wiki.access.user_or_role') }}">
                <option value="user">{{ __('wiki::wiki.access.user') }}</option>
                <option value="role">{{ __('wiki::wiki.access.role') }}</option>
            </select>
            <input type="text" name="grantee" value="{{ old('grantee') }}" maxlength="191" placeholder="{{ __('wiki::wiki.access.grantee_placeholder') }}" aria-label="{{ __('wiki::wiki.access.who') }}" class="wiki-grow">
            <select name="ability" aria-label="{{ __('wiki::wiki.access.ability') }}">
                <option value="view">{{ __('wiki::wiki.access.can_view') }}</option>
                <option value="edit">{{ __('wiki::wiki.access.can_edit') }}</option>
                <option value="admin">{{ __('wiki::wiki.access.is_admin') }}</option>
            </select>
        </div>
        @error('grantee') <p class="wiki-error">{{ $message }}</p> @enderror

        <div class="wiki-row"><button type="submit">{{ __('wiki::wiki.access.save') }}</button></div>
    </form>
@endsection
