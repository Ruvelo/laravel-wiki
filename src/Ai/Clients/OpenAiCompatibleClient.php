<?php

declare(strict_types=1);

namespace Ruvelo\Wiki\Ai\Clients;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Ruvelo\Wiki\Ai\AiException;
use Ruvelo\Wiki\Ai\Contracts\LanguageModel;

/**
 * Any OpenAI-compatible chat completions API: OpenAI itself, Azure OpenAI
 * behind a compatible gateway, or a local Ollama, LM Studio or vLLM server.
 */
final class OpenAiCompatibleClient implements LanguageModel
{
    public const DEFAULT_URL = 'https://api.openai.com/v1';

    public function __construct(
        private readonly string $apiKey,
        private readonly string $model,
        private readonly ?string $baseUrl = null,
        private readonly int $timeout = 120,
    ) {}

    public static function fromConfig(): self
    {
        $model = config('wiki.ai.model');

        if (! is_string($model) || $model === '') {
            throw new AiException('Set wiki.ai.model (WIKI_AI_MODEL) to use an OpenAI-compatible provider.');
        }

        return new self(
            apiKey: (string) config('wiki.ai.api_key'),
            model: $model,
            baseUrl: config('wiki.ai.base_url') ?: null,
            timeout: (int) config('wiki.ai.timeout', 120),
        );
    }

    public function generate(string $system, string $prompt): string
    {
        try {
            $response = Http::timeout($this->timeout)
                ->retry(2, 1000, throw: false)
                ->withToken($this->apiKey)
                ->acceptJson()
                ->post(rtrim($this->baseUrl ?? self::DEFAULT_URL, '/').'/chat/completions', [
                    'model' => $this->model,
                    'messages' => [
                        ['role' => 'system', 'content' => $system],
                        ['role' => 'user', 'content' => $prompt],
                    ],
                ]);
        } catch (ConnectionException $e) {
            throw AiException::provider('openai', $e->getMessage());
        }

        if ($response->failed()) {
            $error = $response->json('error.message');

            throw AiException::provider('openai', is_string($error) ? $error : "HTTP {$response->status()}");
        }

        $text = $response->json('choices.0.message.content');

        if (! is_string($text) || trim($text) === '') {
            $refusal = $response->json('choices.0.message.refusal');

            throw new AiException(is_string($refusal) && $refusal !== '' ? 'The model declined to answer this question.' : 'The AI provider (openai) returned an empty answer.');
        }

        return $text;
    }
}
