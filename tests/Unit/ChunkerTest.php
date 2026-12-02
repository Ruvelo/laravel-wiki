<?php

declare(strict_types=1);

namespace Ruvelo\Wiki\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Ruvelo\Wiki\Ai\Chunker;
use Ruvelo\Wiki\Ai\EmbeddingIndex;
use Ruvelo\Wiki\Ai\Retriever;
use Ruvelo\Wiki\Models\Page;

class ChunkerTest extends TestCase
{
    public function test_pages_split_by_heading_and_long_sections_by_paragraph(): void
    {
        $page = new Page(['body' => "Intro.\n\n## Setup\n\n".str_repeat('a', 150)."\n\n".str_repeat('b', 150)."\n\n```\n## not a heading\n```\n\n### Done\n\nEnd."]);

        $chunks = (new Chunker(200))->chunks($page);

        $this->assertSame([null, 'Setup', 'Setup', 'Done'], array_column($chunks, 'heading'));
        $this->assertSame([0, 1, 2, 3], array_column($chunks, 'position'));
        $this->assertSame('Intro.', $chunks[0]['text']);
        $this->assertStringContainsString('## not a heading', $chunks[2]['text']);
    }

    public function test_question_terms_drop_stopwords_and_stem(): void
    {
        $this->assertSame(['refund', 'approv', 'gift', 'card'], Retriever::terms('How are the refunds approved for gift cards?'));
    }

    public function test_cosine_similarity(): void
    {
        $this->assertEqualsWithDelta(1.0, EmbeddingIndex::cosine([1.0, 0.0], [2.0, 0.0]), 1e-9);
        $this->assertEqualsWithDelta(0.0, EmbeddingIndex::cosine([1.0, 0.0], [0.0, 1.0]), 1e-9);
        $this->assertSame(0.0, EmbeddingIndex::cosine([], [1.0]));
    }
}
