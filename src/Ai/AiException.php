<?php

declare(strict_types=1);

namespace Ruvelo\Wiki\Ai;

use Ruvelo\Wiki\Exceptions\WikiException;

/**
 * "Ask the wiki" couldn't answer: it is not configured, the provider failed,
 * or the model declined. The message is safe to show to the user.
 */
final class AiException extends WikiException
{
    public static function disabled(): self
    {
        return new self('Ask the wiki is not set up: it needs wiki.ai.api_key (WIKI_AI_KEY).');
    }

    public static function provider(string $provider, string $reason): self
    {
        return new self("The AI provider ({$provider}) failed: {$reason}");
    }
}
