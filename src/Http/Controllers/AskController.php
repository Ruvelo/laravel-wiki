<?php

declare(strict_types=1);

namespace Ruvelo\Wiki\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Ruvelo\Wiki\Ai\AiException;
use Ruvelo\Wiki\Wiki;
use Symfony\Component\HttpFoundation\Response;

/**
 * "Ask the wiki": a question in, an answer from the pages the asker may
 * view, with citations.
 */
class AskController extends Controller
{
    public function form(Request $request): Response|RedirectResponse
    {
        if ($redirect = $this->guard($request)) {
            return $redirect;
        }

        return response()->view('wiki::ask', [
            'question' => (string) $request->query('q', ''),
            'answer' => null,
            'answerHtml' => null,
            'error' => null,
            'enabled' => Wiki::aiEnabled(),
        ]);
    }

    public function ask(Request $request): Response|RedirectResponse
    {
        if ($redirect = $this->guard($request)) {
            return $redirect;
        }

        $data = $request->validate(['question' => ['required', 'string', 'max:1000']]);
        $answer = $error = null;

        try {
            $answer = Wiki::ask($data['question'], $request->user());
        } catch (AiException $e) {
            $error = $e->getMessage();
        }

        return response()->view('wiki::ask', [
            'question' => $data['question'],
            'answer' => $answer,
            'answerHtml' => $answer === null ? null : self::html($answer->text, $answer->sources),
            'error' => $error,
            'enabled' => Wiki::aiEnabled(),
        ], $error === null ? 200 : 503);
    }

    /**
     * The answer's Markdown as safe HTML, with [n] turned into links to the
     * cited pages.
     *
     * @param  list<array{n: int, title: string, slug: string, url: string|null}>  $sources
     */
    public static function html(string $text, array $sources): string
    {
        $html = Str::markdown($text, ['html_input' => 'escape', 'allow_unsafe_links' => false]);

        return preg_replace_callback('/\[(\d+)\]/', function (array $m) use ($sources): string {
            $source = $sources[(int) $m[1] - 1] ?? null;

            return $source === null || $source['url'] === null
                ? $m[0]
                : '<sup><a class="wiki-cite" href="'.e($source['url']).'" title="'.e($source['title']).'">['.$m[1].']</a></sup>';
        }, $html) ?? $html;
    }

    private function guard(Request $request): ?RedirectResponse
    {
        if ($request->user() !== null || config('wiki.ai.allow_guests', false)) {
            return null;
        }

        if (Route::has('login')) {
            return redirect()->guest(route('login'));
        }

        abort(403);
    }
}
