<?php

declare(strict_types=1);

namespace Ruvelo\Wiki\Ai\Contracts;

use Ruvelo\Wiki\Ai\AiException;

/**
 * Turns text into vectors, so passages can be found by meaning. Implement it
 * to use any provider: set `wiki.ai.embeddings.provider` to your class.
 */
interface Embedder
{
    /**
     * One vector per text, in the same order.
     *
     * @param  list<string>  $texts
     * @return list<list<float>>
     *
     * @throws AiException
     */
    public function embed(array $texts): array;

    /**
     * A name for the model, stored with each vector so a change of model
     * re-indexes instead of comparing vectors that don't match.
     */
    public function model(): string;
}
