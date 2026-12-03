<?php

declare(strict_types=1);

namespace Ruvelo\Wiki\Ai\Clients;

use Illuminate\Support\Facades\Http;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;

/**
 * A PSR-18 client for the Anthropic SDK that sends each request through
 * Laravel's HTTP client, so Http::fake(), Http::preventStrayRequests() and
 * the request events apply to it like to any other call.
 *
 * Handing the SDK `Http::buildClient()` instead looks the same, but that
 * Guzzle client's handlers expect options only Laravel's own requests carry,
 * and fail on Laravel 12.
 *
 * @internal
 */
final class LaravelHttpTransport implements ClientInterface
{
    /** Guzzle sets these from the request itself. */
    private const SKIPPED_HEADERS = ['host', 'content-length', 'content-type'];

    public function __construct(private readonly int $timeout = 120) {}

    public function sendRequest(RequestInterface $request): ResponseInterface
    {
        $headers = [];
        foreach ($request->getHeaders() as $name => $values) {
            if (! in_array(strtolower((string) $name), self::SKIPPED_HEADERS, true)) {
                $headers[(string) $name] = implode(', ', $values);
            }
        }

        $pending = Http::timeout($this->timeout)->withHeaders($headers);

        $body = (string) $request->getBody();
        if ($body !== '') {
            $pending = $pending->withBody($body, $request->getHeaderLine('Content-Type') ?: 'application/json');
        }

        return $pending->send($request->getMethod(), (string) $request->getUri())->toPsrResponse();
    }
}
