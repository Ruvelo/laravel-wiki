<?php

declare(strict_types=1);

namespace Ruvelo\Wiki\Ai\Clients;

use Anthropic\Client;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Ruvelo\Wiki\Ai\AiException;
use Ruvelo\Wiki\Ai\Contracts\LanguageModel;
use Throwable;

/**
 * Claude, through the Anthropic Messages API.
 *
 * Uses the official SDK (anthropic-ai/sdk 1.16 or later) when it is
 * installed, and plain HTTP otherwise. Either way requests go through Laravel's HTTP client, so
 * Http::fake() works in your tests.
 */
final class AnthropicClient implements LanguageModel
{
    public const DEFAULT_MODEL = 'claude-opus-5-5';

    public const DEFAULT_URL = 'https://api.anthropic.com';

    private const API_VERSION = '2026-10-21';

    private const FALLBACK_BETA = 'server-side-fallback-2026-07-01';

    public function __construct(
        private readonly string $apiKey,
        private readonly string $model = self::DEFAULT_MODEL,
        private readonly ?string $baseUrl = null,
        private readonly int $maxTokens = 16000,
        private readonly ?string $effort = 'medium',
        private readonly bool $fallbacks = true,
        private readonly int $timeout = 120,
        private readonly ?bool $useSdk = null,
    ) {}

    public static function fromConfig(): self
    {
        $effort = config('wiki.ai.effort', 'medium');

        return new self(
            apiKey: (string) config('wiki.ai.api_key'),
            model: (string) (config('wiki.ai.model') ?: self::DEFAULT_MODEL),
            baseUrl: config('wiki.ai.base_url') ?: null,
            maxTokens: (int) config('wiki.ai.max_tokens', 16000),
            effort: is_string($effort) && $effort !== '' ? $effort : null,
            fallbacks: (bool) config('wiki.ai.fallbacks', true),
            timeout: (int) config('wiki.ai.timeout', 120),
        );
    }

    public function generate(string $system, string $prompt): string
    {
        $useSdk = $this->useSdk ?? self::sdkInstalled();

        [$stopReason, $text] = $useSdk ? $this->viaSdk($system, $prompt) : $this->viaHttp($system, $prompt);

        if ($stopReason === 'refusal') {
            throw new AiException('The model declined to answer this question.');
        }

        if (trim($text) === '') {
            throw AiException::provider('anthropic', "empty answer (stop reason: {$stopReason})");
        }

        return $text;
    }

    /**
     * The SDK, at a version that knows server-side fallbacks (1.16+). An
     * older one is left alone and plain HTTP used instead.
     */
    public static function sdkInstalled(): bool
    {
        return class_exists(Client::class)
            && defined('Anthropic\\VERSION')
            && version_compare((string) constant('Anthropic\\VERSION'), '1.16.0', '>=');
    }

    /**
     * @return 'low'|'medium'|'high'|'xhigh'|'max'|null
     */
    private function effort(): ?string
    {
        return match ($this->effort) {
            'low' => 'low',
            'medium' => 'medium',
            'high' => 'high',
            'xhigh' => 'xhigh',
            'max' => 'max',
            default => null,
        };
    }

    /**
     * @return array{string, string} stop reason and text
     */
    private function viaSdk(string $system, string $prompt): array
    {
        $client = new Client(
            apiKey: $this->apiKey,
            baseUrl: rtrim($this->baseUrl ?? self::DEFAULT_URL, '/'),
            requestOptions: [
                // Laravel's Guzzle client, so Http::fake() and its events apply.
                'transporter' => Http::timeout($this->timeout)->buildClient(),
                'timeout' => (float) $this->timeout,
            ],
            openTelemetry: false,
        );

        try {
            $message = $client->beta->messages->create(
                maxTokens: $this->maxTokens,
                messages: [['role' => 'user', 'content' => $prompt]],
                model: $this->model,
                fallbacks: $this->fallbacks ? 'default' : null,
                outputConfig: ($effort = $this->effort()) === null ? null : ['effort' => $effort],
                system: $system,
                betas: $this->fallbacks ? [self::FALLBACK_BETA] : null,
            );
        } catch (Throwable $e) {
            // The SDK's API errors (rate limits, overload, bad key...) and
            // transport errors alike: the caller only needs a message.
            throw AiException::provider('anthropic', $e->getMessage());
        }

        $text = '';
        foreach ($message->content as $block) {
            if ($block->type === 'text' && property_exists($block, 'text')) {
                $text .= $block->text;
            }
        }

        return [(string) $message->stopReason, $text];
    }

    /**
     * @return array{string, string} stop reason and text
     */
    private function viaHttp(string $system, string $prompt): array
    {
        $body = array_filter([
            'model' => $this->model,
            'max_tokens' => $this->maxTokens,
            'system' => $system,
            'messages' => [['role' => 'user', 'content' => $prompt]],
            'output_config' => ($effort = $this->effort()) === null ? null : ['effort' => $effort],
            'fallbacks' => $this->fallbacks ? 'default' : null,
        ], fn (mixed $value): bool => $value !== null);

        try {
            $response = Http::timeout($this->timeout)
                ->retry(2, 1000, throw: false)
                // As the official SDK sends them for this API version.
                ->withToken($this->apiKey)
                ->withHeaders(array_filter([
                    'anthropic-version' => self::API_VERSION,
                    'anthropic-beta' => $this->fallbacks ? self::FALLBACK_BETA : null,
                ]))
                ->acceptJson()
                ->post(rtrim($this->baseUrl ?? self::DEFAULT_URL, '/').'/v1/messages', $body);
        } catch (ConnectionException $e) {
            throw AiException::provider('anthropic', $e->getMessage());
        }

        if ($response->failed()) {
            $error = $response->json('error.message');

            throw AiException::provider('anthropic', is_string($error) ? $error : "HTTP {$response->status()}");
        }

        $text = '';
        foreach ((array) $response->json('content', []) as $block) {
            if (is_array($block) && ($block['type'] ?? null) === 'text' && is_string($block['text'] ?? null)) {
                $text .= $block['text'];
            }
        }

        return [(string) $response->json('stop_reason'), $text];
    }
}
