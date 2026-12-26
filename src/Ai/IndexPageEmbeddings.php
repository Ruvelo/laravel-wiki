<?php

declare(strict_types=1);

namespace Ruvelo\Wiki\Ai;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Ruvelo\Wiki\Models\Page;

/**
 * Re-indexes one page's passages and embeddings after a save. Runs after
 * the response is sent, or on your queue with `wiki.ai.embeddings.queue`,
 * so the embeddings API never slows a save down.
 */
class IndexPageEmbeddings implements ShouldQueue
{
    use Dispatchable;
    use Queueable;

    public function __construct(public readonly int $pageId) {}

    public function handle(EmbeddingIndex $index): void
    {
        $page = Page::query()->find($this->pageId);

        // Deleted since it was saved: its passages went with it.
        if ($page !== null) {
            rescue(fn () => $index->index($page), report: true);
        }
    }
}
