<?php

declare(strict_types=1);

namespace Ruvelo\Wiki\Mcp\Tools;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;
use Ruvelo\Wiki\Ai\AiException;
use Ruvelo\Wiki\Wiki;

/**
 * Offered when "Ask the wiki" is configured (`wiki.ai.api_key`). Answers
 * only from pages the signed-in user may view.
 */
#[IsReadOnly]
class AskWiki extends Tool
{
    protected string $name = 'ask_wiki';

    protected string $title = 'Ask the wiki';

    protected string $description = 'Ask a question in plain language and get an answer written from the wiki pages you can see, with numbered citations to those pages. Good for "how do we…" questions; use search_pages and read_page when you need the full text.';

    public function shouldRegister(): bool
    {
        return Wiki::aiEnabled();
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'question' => $schema->string()->max(1000)->description('The question, e.g. "How long do customers have to ask for a refund?"')->required(),
        ];
    }

    public function handle(Request $request): Response|ResponseFactory
    {
        if ($request->user() === null && ! config('wiki.ai.allow_guests', false)) {
            return Response::error('Asking the wiki needs a signed-in user.');
        }

        $data = $request->validate(['question' => ['required', 'string', 'max:1000']]);

        try {
            $answer = Wiki::ask($data['question'], $request->user());
        } catch (AiException $e) {
            return Response::error($e->getMessage());
        }

        return Response::structured($answer->toArray());
    }
}
