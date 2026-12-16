<?php

declare(strict_types=1);

namespace Ruvelo\Wiki\Ai\Clients;

use Anthropic\Client;
use Http\Discovery\Psr17FactoryDiscovery;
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

    /** The version anthropic-ai/sdk 1.16 sends; the plain HTTP path matches it. */
    public const API_VERSION = '2026-10-21';

    /** `wiki.ai.token_type`: an API key (the default) or an OAuth access token. */
    public const API_KEY = 'api_key';

    public const OAUTH = 'oauth';

    private const FALLBACK_BETA = 'server-side-fallback-2026-07-01';

    private const OAUTH_BETA = 'oauth-2025-04-20';

    public function __construct(
        private readonly string $apiKey,
        private readonly string $model = self::DEFAULT_MODEL,
        private readonly ?string $baseUrl = null,
        private readonly int $maxTokens = 16000,
        private readonly ?string $effort = 'medium',
        private readonly bool $fallbacks = true,
        private readonly int $timeout = 120,
        private readonly ?bool $useSdk = null,
        private readonly string $tokenType = self::API_KEY,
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
            tokenType: config('wiki.ai.token_type') === self::OAUTH ? self::OAUTH : self::API_KEY,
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

    /** @var bool|null whether the SDK can start here, worked out once */
    private static ?bool $sdkUsable = null;

    /**
     * The SDK, at a version that knows server-side fallbacks (1.16+), and
     * able to start: it finds its PSR-17 factories through
     * php-http/discovery, which needs a recent discovery and, with Guzzle,
     * guzzlehttp/psr7 2.x. Otherwise the SDK is left alone and plain HTTP
     * used, which works everywhere.
     */
    public static function sdkInstalled(): bool
    {
        return self::$sdkUsable ??= class_exists(Client::class)
            && defined('Anthropic\\VERSION')
            && version_compare((string) constant('Anthropic\\VERSION'), '1.16.0', '>=')
            && self::psr17Available();
    }

    private static function psr17Available(): bool
    {
        // An old discovery has no findUriFactory(): that Error is caught too.
        try {
            Psr17FactoryDiscovery::findUriFactory();
            Psr17FactoryDiscovery::findStreamFactory();
            Psr17FactoryDiscovery::findRequestFactory();

            return true;
        } catch (Throwable) {
            return false;
        }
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
        try {
            $client = $this->sdkClient();
            $message = $client->beta->messages->create(
                maxTokens: $this->maxTokens,
                messages: [['role' => 'user', 'content' => $prompt]],
                model: $this->model,
                fallbacks: $this->fallbacks ? 'default' : null,
                outputConfig: ($effort = $this->effort()) === null ? null : ['effort' => $effort],
                system: $system,
                betas: $this->betas() === [] ? null : $this->betas(),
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
     * The SDK client, given the key as what it is: an API key by default, an
     * OAuth access token only when `wiki.ai.token_type` is "oauth". It never
     * reads credentials from the environment, since one is always passed.
     *
     * @internal public for tests
     */
    public function sdkClient(): Client
    {
        $oauth = $this->tokenType === self::OAUTH;

        return new Client(
            apiKey: $oauth ? null : $this->apiKey,
            authToken: $oauth ? $this->apiKey : null,
            baseUrl: rtrim($this->baseUrl ?? self::DEFAULT_URL, '/'),
            requestOptions: [
                // Through Laravel's HTTP client, so Http::fake() and its events apply.
                // The transport sets the timeout: anthropic-ai/sdk 1.21 and later
                // refuse a `timeout` option next to a transporter of your own.
                'transporter' => new LaravelHttpTransport($this->timeout),
            ],
            openTelemetry: false,
        );
    }

    /**
     * @return list<string>
     */
    private function betas(): array
    {
        return array_values(array_filter([
            $this->fallbacks ? self::FALLBACK_BETA : null,
            $this->tokenType === self::OAUTH ? self::OAUTH_BETA : null,
        ]));
    }

    /**
     * Authentication as the API documents it: `x-api-key` for an API key;
     * `Authorization: Bearer` plus the OAuth beta for an OAuth access token.
     *
     * @return array<string, string>
     */
    public function httpHeaders(): array
    {
        $headers = $this->tokenType === self::OAUTH
            ? ['Authorization' => 'Bearer '.$this->apiKey]
            : ['x-api-key' => $this->apiKey];

        $headers['anthropic-version'] = self::API_VERSION;
        $headers['Content-Type'] = 'application/json';

        if (($betas = $this->betas()) !== []) {
            $headers['anthropic-beta'] = implode(',', $betas);
        }

        return $headers;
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
                ->withHeaders($this->httpHeaders())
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
