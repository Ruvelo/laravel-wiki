@extends('wiki::layout')

@section('title', __('wiki::wiki.ask.title'))

@section('content')
    <div class="wiki-head">
        <h1>{{ __('wiki::wiki.ask.title') }}</h1>
    </div>

    @unless ($enabled)
        <p class="wiki-muted">{!! __('wiki::wiki.ask.not_set_up', ['search' => e(route('wiki.search'))]) !!}</p>
    @else
        <p class="wiki-muted">{{ __('wiki::wiki.ask.intro') }}</p>

        <form method="post" action="{{ route('wiki.ask.answer') }}">
            @csrf
            <label for="wiki-question">{{ __('wiki::wiki.ask.question') }}</label>
            <textarea id="wiki-question" name="question" rows="3" maxlength="1000" required class="wiki-short">{{ old('question', $question) }}</textarea>
            @error('question') <p class="wiki-error">{{ $message }}</p> @enderror
            <div class="wiki-row"><button type="submit">{{ __('wiki::wiki.ask.ask') }}</button></div>
        </form>

        @if ($error)
            <p class="wiki-error" role="alert">{{ $error }}</p>
        @endif

        @if ($answer)
            <section class="wiki-answer" aria-label="{{ __('wiki::wiki.ask.answer') }}">
                <div class="wiki-prose">{!! $answerHtml !!}</div>
            </section>

            @if ($answer->citations !== [])
                <aside class="wiki-backlinks">
                    <h2>{{ __('wiki::wiki.ask.sources') }}</h2>
                    <ul>
                        @foreach ($answer->citations as $citation)
                            <li><a href="{{ $citation['url'] ?? '#' }}">[{{ $citation['n'] }}] {{ $citation['title'] }}</a></li>
                        @endforeach
                    </ul>
                </aside>
            @elseif ($answer->sources !== [])
                <aside class="wiki-backlinks">
                    <h2>{{ __('wiki::wiki.ask.pages_read') }}</h2>
                    <ul>
                        @foreach ($answer->sources as $source)
                            <li><a href="{{ $source['url'] ?? '#' }}">{{ $source['title'] }}</a></li>
                        @endforeach
                    </ul>
                </aside>
            @endif
        @endif
    @endunless
@endsection
