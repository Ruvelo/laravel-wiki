<?php

declare(strict_types=1);

namespace Ruvelo\Wiki\Http\Controllers\Api;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Ruvelo\Wiki\Ai\AiException;
use Ruvelo\Wiki\Wiki;

class AskController extends Controller
{
    /**
     * POST /ask {question}: an answer from the pages the caller may view.
     */
    public function __invoke(Request $request): JsonResponse
    {
        if (! Wiki::aiEnabled()) {
            return response()->json(['message' => AiException::disabled()->getMessage()], 503);
        }

        if ($request->user() === null && ! config('wiki.ai.allow_guests', false)) {
            return response()->json(['message' => 'Sign in to ask the wiki.'], 401);
        }

        $data = $request->validate(['question' => ['required', 'string', 'max:1000']]);

        try {
            return response()->json(Wiki::ask($data['question'], $request->user())->toArray());
        } catch (AiException $e) {
            return response()->json(['message' => $e->getMessage()], 502);
        }
    }
}
