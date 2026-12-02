<?php

declare(strict_types=1);

namespace Ruvelo\Wiki\Ai\Embeddings;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Ruvelo\Wiki\Ai\AiException;
use Ruvelo\Wiki\Ai\Contracts\Embedder;

/**
 * Any API with OpenAI's /embeddings shape: OpenAI, Voyage AI
 * (https://api.voyageai.com/v1), or a local Ollama (http://localhost:11434/v1).
 */
final class OpenAiCompatibleEmbedder implements Embedder
{
    /** Texts sent per request. */
    private const BATCH = 64;

    public function __construct(
        private readonly string $apiKey,
        private readonly string $model,
        private readonly string $baseUrl = 'https://api.openai.com/v1',
        private readonly int $timeout = 60,
    ) {}

    public static function fromConfig(): self
    {
        $model = config('wiki.ai.embeddings.model');

        if (! is_string($model) || $model === '') {
            throw new AiException('Set wiki.ai.embeddings.model (WIKI_AI_EMBEDDINGS_MODEL) to use embeddings.');
        }

        return new self(
            apiKey: (string) (config('wiki.ai.embeddings.api_key') ?: config('wiki.ai.api_key')),
            model: $model,
            baseUrl: (string) (config('wiki.ai.embeddings.base_url') ?: 'https://api.openai.com/v1'),
        );
    }

    public function model(): string
    {
        return $this->model;
    }

    public function embed(array $texts): array
    {
        $vectors = [];

        foreach (array_chunk($texts, self::BATCH) as $batch) {
            try {
                $response = Http::timeout($this->timeout)
                    ->retry(2, 1000, throw: false)
                    ->withToken($this->apiKey)
                    ->acceptJson()
                    ->post(rtrim($this->baseUrl, '/').'/embeddings', ['model' => $this->model, 'input' => $batch]);
            } catch (ConnectionException $e) {
                throw AiException::provider('embeddings', $e->getMessage());
            }

            if ($response->failed()) {
                $error = $response->json('error.message');

                throw AiException::provider('embeddings', is_string($error) ? $error : "HTTP {$response->status()}");
            }

            $data = (array) $response->json('data', []);
            usort($data, fn (mixed $a, mixed $b): int => (is_array($a) ? ($a['index'] ?? 0) : 0) <=> (is_array($b) ? ($b['index'] ?? 0) : 0));

            foreach ($data as $item) {
                $vectors[] = array_values(array_map(floatval(...), is_array($item) ? (array) ($item['embedding'] ?? []) : []));
            }
        }

        if (count($vectors) !== count($texts)) {
            throw AiException::provider('embeddings', 'got '.count($vectors).' vectors for '.count($texts).' texts');
        }

        return $vectors;
    }
}
