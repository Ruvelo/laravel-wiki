<?php

declare(strict_types=1);

namespace Ruvelo\Wiki\Ai;

/**
 * An answer from "Ask the wiki". `text` is Markdown with [n] markers;
 * `citations` are the pages those markers point to, in order of first use,
 * and `sources` every page the model was shown.
 */
final class Answer
{
    /**
     * @param  list<array{n: int, title: string, slug: string, url: string|null}>  $citations
     * @param  list<array{n: int, title: string, slug: string, url: string|null}>  $sources
     */
    public function __construct(
        public readonly string $question,
        public readonly string $text,
        public readonly array $citations,
        public readonly array $sources,
        public readonly bool $answered = true,
    ) {}

    /**
     * @return array{question: string, answer: string, answered: bool, citations: list<array{n: int, title: string, slug: string, url: string|null}>, sources: list<array{n: int, title: string, slug: string, url: string|null}>}
     */
    public function toArray(): array
    {
        return [
            'question' => $this->question,
            'answer' => $this->text,
            'answered' => $this->answered,
            'citations' => $this->citations,
            'sources' => $this->sources,
        ];
    }
}
