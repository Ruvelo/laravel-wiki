@extends('wiki::layout')

@section('title', $page ? __('wiki::wiki.edit.editing', ['title' => $page->title]) : __('wiki::wiki.edit.new_page'))
@section('wide', true)

@section('content')
    <div class="wiki-head">
        <h1>{{ $page ? __('wiki::wiki.edit.editing', ['title' => $page->title]) : __('wiki::wiki.edit.new_page') }}</h1>
        @if ($page)
            <div class="wiki-actions">
                <a href="{{ route('wiki.show', $page) }}">{{ __('wiki::wiki.edit.cancel') }}</a>
            </div>
        @endif
    </div>

    <form method="post" action="{{ $page ? route('wiki.update', $page) : route('wiki.store') }}" class="wiki-editor">
        @csrf
        @if ($page)
            @method('put')
            <input type="hidden" name="base" value="{{ old('base', $base) }}">
        @endif

        <div>
            <label for="wiki-title">{{ __('wiki::wiki.edit.title') }}</label>
            <input id="wiki-title" type="text" name="title" value="{{ old('title', $title) }}" required maxlength="255" @unless($page) autofocus @endunless>
            @if ($page)
                <p class="wiki-muted"><small>{{ __('wiki::wiki.edit.renaming', ['path' => '/'.config('wiki.path').'/'.$page->slug]) }}</small></p>
            @endif
            @error('title') <p class="wiki-error">{{ $message }}</p> @enderror

            @if (isset($spaces) && ($spaces->count() > 1 || ($page && $spaces->isNotEmpty() && ! $spaces->contains('slug', $space))))
                <label for="wiki-space">{{ __('wiki::wiki.edit.space') }}</label>
                <select id="wiki-space" name="space">
                    @if ($page && ! $spaces->contains('slug', $space))
                        <option value="{{ $space }}" selected>{{ $page->space?->name }}</option>
                    @endif
                    @foreach ($spaces as $option)
                        <option value="{{ $option->slug }}" @selected(old('space', $space ?: \Ruvelo\Wiki\Models\Space::default()->slug) === $option->slug)>{{ $option->name }}{{ $option->visibility === 'public' ? '' : ' ('.__('wiki::wiki.visibility.'.$option->visibility).')' }}</option>
                    @endforeach
                </select>
                @error('space') <p class="wiki-error">{{ $message }}</p> @enderror
            @endif

            <label for="wiki-body">{{ __('wiki::wiki.edit.content') }}</label>
            <textarea id="wiki-body" name="body" spellcheck="true" @if($page) autofocus @endif>{{ old('body', $body) }}</textarea>
            @error('body') <p class="wiki-error">{{ $message }}</p> @enderror

            <details class="wiki-help">
                <summary>{{ __('wiki::wiki.edit.formatting_help') }}</summary>
                <p>
                    {!! __('wiki::wiki.edit.help') !!}
                </p>
            </details>

            <label for="wiki-summary">{{ __('wiki::wiki.edit.summary') }} <span class="wiki-muted">{{ __('wiki::wiki.edit.optional') }}</span></label>
            <input id="wiki-summary" type="text" name="summary" value="{{ old('summary', $summary ?? '') }}" maxlength="255" placeholder="{{ __('wiki::wiki.edit.summary_placeholder') }}">
            @error('summary') <p class="wiki-error">{{ $message }}</p> @enderror

            <div class="wiki-row">
                <button type="submit" name="action" value="save">{{ $page ? __('wiki::wiki.edit.save') : __('wiki::wiki.edit.create') }}</button>
                <button type="submit" name="action" value="preview" class="wiki-btn--quiet" data-wiki-preview-button>{{ __('wiki::wiki.edit.preview') }}</button>
            </div>
        </div>

        <section class="wiki-editor-preview" aria-label="{{ __('wiki::wiki.edit.preview') }}" aria-live="polite">
            <p class="wiki-muted"><small>{{ __('wiki::wiki.edit.preview') }}</small></p>
            <div class="wiki-prose" id="wiki-preview">{!! $preview !!}</div>
        </section>
    </form>

    @if ($page && \Ruvelo\Wiki\Wiki::canDelete(auth()->user(), $page))
        <form method="post" action="{{ route('wiki.destroy', $page) }}" data-wiki-confirm="{{ __('wiki::wiki.edit.confirm_delete') }}" class="wiki-row wiki-row--apart">
            @csrf
            @method('delete')
            <button type="submit" class="wiki-btn--danger">{{ __('wiki::wiki.edit.delete') }}</button>
        </form>
    @endif

    <script @if (\Illuminate\Support\Facades\Vite::cspNonce()) nonce="{{ \Illuminate\Support\Facades\Vite::cspNonce() }}" @endif>
        // Live preview: re-render a moment after typing stops. Without
        // JavaScript the Preview button does the same with a round trip.
        (() => {
            const form = document.querySelector('.wiki-editor');
            const body = form.querySelector('textarea[name=body]');
            const pane = document.getElementById('wiki-preview');
            let timer, pending;

            form.querySelector('[data-wiki-preview-button]').hidden = true;

            document.querySelectorAll('[data-wiki-confirm]').forEach((danger) => {
                danger.addEventListener('submit', (event) => {
                    if (!confirm(danger.dataset.wikiConfirm)) event.preventDefault();
                });
            });

            body.addEventListener('input', () => {
                clearTimeout(timer);
                timer = setTimeout(async () => {
                    pending?.abort();
                    pending = new AbortController();
                    try {
                        const response = await fetch(@json(route('wiki.preview')), {
                            method: 'POST',
                            signal: pending.signal,
                            headers: { 'X-CSRF-TOKEN': form.querySelector('[name=_token]').value, 'Accept': 'text/html' },
                            body: new URLSearchParams({ body: body.value }),
                        });
                        if (response.ok) pane.innerHTML = await response.text();
                    } catch (error) {
                        if (error.name !== 'AbortError') throw error;
                    }
                }, 300);
            });
        })();
    </script>
@endsection
