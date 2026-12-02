@extends('wiki::layout')

@section('title', 'Access: '.($page ? $page->title : $space->name))

@section('content')
    <div class="wiki-head">
        <h1>Who can access {{ $page ? '“'.$page->title.'”' : 'the '.$space->name.' space' }}</h1>
        <div class="wiki-actions">
            <a href="{{ $page ? route('wiki.show', $page) : route('wiki.spaces.show', $space) }}">Back</a>
        </div>
    </div>

    <form method="post" action="{{ $page ? route('wiki.access.page.update', $page) : route('wiki.access.space.update', $space) }}">
        @csrf
        @method('put')

        @if ($page)
            <p class="wiki-muted">This page is in the <a href="{{ route('wiki.spaces.show', $space) }}">{{ $space->name }}</a> space, which is {{ $space->visibility === 'public' ? 'visible to everyone' : ($space->visibility === 'members' ? 'visible to signed-in users' : 'private') }}. A page can be stricter than its space, never looser.</p>

            <label for="wiki-visibility">Who can see this page</label>
            <select id="wiki-visibility" name="visibility">
                <option value="inherit" @selected($page->visibility === null)>As the space</option>
                <option value="members" @selected($page->visibility === 'members')>Signed-in users</option>
                <option value="private" @selected($page->visibility === 'private')>Only people given access</option>
            </select>
        @else
            <label for="wiki-space-name">Name</label>
            <input id="wiki-space-name" type="text" name="name" value="{{ old('name', $space->name) }}" required maxlength="255">

            <label for="wiki-space-description">Description</label>
            <input id="wiki-space-description" type="text" name="description" value="{{ old('description', $space->description) }}" maxlength="255">

            <label for="wiki-visibility">Who can see it</label>
            <select id="wiki-visibility" name="visibility">
                <option value="public" @selected($space->visibility === 'public')>Everyone</option>
                <option value="members" @selected($space->visibility === 'members')>Signed-in users</option>
                <option value="private" @selected($space->visibility === 'private')>Only people given access</option>
            </select>
        @endif
        @error('visibility') <p class="wiki-error">{{ $message }}</p> @enderror

        <h2>People and roles given access</h2>
        <p class="wiki-muted"><small>View: read. Edit: read and change{{ $page ? '' : ', and add pages' }}. Admin: also manage this access. {{ $page ? 'People with access to the whole space also have it here.' : 'Applies to every page in the space.' }}</small></p>

        @if ($grants->isEmpty())
            <p class="wiki-muted">Nobody yet.</p>
        @else
            <table class="wiki-table">
                <thead><tr><th>Who</th><th>Can</th><th>Remove</th></tr></thead>
                <tbody>
                    @foreach ($grants as $grant)
                        <tr>
                            <td>{{ $grant->granteeLabel() }}</td>
                            <td>{{ $grant->ability }}</td>
                            <td><input type="checkbox" name="remove[]" value="{{ $grant->id }}" aria-label="Remove {{ $grant->granteeLabel() }}"></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif

        <h3>Give access</h3>
        <div class="wiki-row">
            <select name="grantee_type" aria-label="User or role">
                <option value="user">User (ID or email)</option>
                <option value="role">Role</option>
            </select>
            <input type="text" name="grantee" value="{{ old('grantee') }}" maxlength="191" placeholder="ada@example.com or editors" aria-label="Who" style="flex: 1; min-width: 12rem">
            <select name="ability" aria-label="Ability">
                <option value="view">can view</option>
                <option value="edit">can edit</option>
                <option value="admin">is admin</option>
            </select>
        </div>
        @error('grantee') <p class="wiki-error">{{ $message }}</p> @enderror

        <div class="wiki-row"><button type="submit">Save</button></div>
    </form>
@endsection
