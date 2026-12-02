<?php

declare(strict_types=1);

namespace Ruvelo\Wiki\Console;

use Illuminate\Console\Command;
use Ruvelo\Wiki\Ai\AiException;
use Ruvelo\Wiki\Ai\EmbeddingIndex;
use Ruvelo\Wiki\Models\Page;
use Ruvelo\Wiki\Wiki;

/**
 * Index every page's passages for AI search by meaning. Pages are indexed
 * as they are saved; run this once after turning embeddings on, or after
 * changing the embeddings model.
 */
final class EmbedCommand extends Command
{
    protected $signature = 'wiki:embed';

    protected $description = 'Compute embeddings of wiki pages for Ask the wiki';

    public function handle(EmbeddingIndex $index): int
    {
        if (! Wiki::aiEnabled() || ! config('wiki.ai.embeddings.enabled', false)) {
            $this->components->error('Embeddings are off: set wiki.ai.api_key and wiki.ai.embeddings.enabled.');

            return self::FAILURE;
        }

        $embedded = 0;

        try {
            Page::query()->orderBy('id')->lazyById(50)->each(function (Page $page) use ($index, &$embedded): void {
                $embedded += $index->index($page);
            });
        } catch (AiException $e) {
            $this->components->error($e->getMessage());

            return self::FAILURE;
        }

        $this->components->info("Embedded {$embedded} passages.");

        return self::SUCCESS;
    }
}
