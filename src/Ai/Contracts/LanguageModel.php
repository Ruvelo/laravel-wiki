<?php

declare(strict_types=1);

namespace Ruvelo\Wiki\Ai\Contracts;

use Ruvelo\Wiki\Ai\AiException;

/**
 * A chat model that answers one prompt. Implement it to use any provider:
 * set `wiki.ai.provider` to your class, or bind this interface.
 */
interface LanguageModel
{
    /**
     * The model's text reply to the prompt, following the system prompt.
     *
     * @throws AiException when the provider fails or declines
     */
    public function generate(string $system, string $prompt): string;
}
