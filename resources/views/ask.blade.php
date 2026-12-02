@extends('wiki::layout')

@section('title', 'Ask the wiki')

@section('content')
    <div class="wiki-head">
        <h1>Ask the wiki</h1>
    </div>

    @unless ($enabled)
        <p class="wiki-muted">Asking isn’t set up on this wiki yet: it needs an AI provider key (<code>WIKI_AI_KEY</code>). <a href="{{ route('wiki.search') }}">Search the pages</a> instead.</p>
    @else
        <p class="wiki-muted">Answers come only from the pages you can see, with links to them. Check what matters: AI can get things wrong.</p>

        <form method="post" action="{{ route('wiki.ask.answer') }}">
            @csrf
            <label for="wiki-question">Your question</label>
            <textarea id="wiki-question" name="question" rows="3" maxlength="1000" required style="min-height: 0">{{ old('question', $question) }}</textarea>
            @error('question') <p class="wiki-error">{{ $message }}</p> @enderror
            <div class="wiki-row"><button type="submit">Ask</button></div>
        </form>

        @if ($error)
            <p class="wiki-error" role="alert">{{ $error }}</p>
        @endif

        @if ($answer)
            <section class="wiki-answer" aria-label="Answer">
                <div class="wiki-prose">{!! $answerHtml !!}</div>
            </section>

            @if ($answer->citations !== [])
                <aside class="wiki-backlinks">
                    <h2>Sources</h2>
                    <ul>
                        @foreach ($answer->citations as $citation)
                            <li><a href="{{ $citation['url'] ?? '#' }}">[{{ $citation['n'] }}] {{ $citation['title'] }}</a></li>
                        @endforeach
                    </ul>
                </aside>
            @elseif ($answer->sources !== [])
                <aside class="wiki-backlinks">
                    <h2>Pages read</h2>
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
