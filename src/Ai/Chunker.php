<?php

declare(strict_types=1);

namespace Ruvelo\Wiki\Ai;

use Ruvelo\Wiki\Models\Page;

/**
 * Splits a page into passages: one per section (by ## and ### headings),
 * with long sections cut at paragraph breaks. The same page always gives
 * the same passages, so stored embeddings line up with fresh ones.
 *
 * @internal
 */
final class Chunker
{
    /** @var int<1, max> */
    private readonly int $maxChars;

    public function __construct(int $maxChars = 1500)
    {
        $this->maxChars = max(200, $maxChars);
    }

    /**
     * @return list<array{position: int, heading: string|null, text: string}>
     */
    public function chunks(Page $page): array
    {
        $sections = [];
        $heading = null;
        $lines = [];
        $fence = null;

        foreach (explode("\n", str_replace("\r\n", "\n", $page->body)) as $line) {
            if (preg_match('/^\s{0,3}(`{3,}|~{3,})/', $line, $m) === 1) {
                $fence = $fence === null ? $m[1][0] : ($m[1][0] === $fence ? null : $fence);
            }

            if ($fence === null && preg_match('/^\s{0,3}#{1,3}\s+(.+?)\s*#*\s*$/', $line, $m) === 1) {
                $sections[] = [$heading, $lines];
                $heading = trim($m[1]);
                $lines = [];

                continue;
            }

            $lines[] = $line;
        }
        $sections[] = [$heading, $lines];

        $chunks = [];
        foreach ($sections as [$sectionHeading, $sectionLines]) {
            foreach ($this->split(trim(implode("\n", $sectionLines))) as $text) {
                if ($text === '' && $sectionHeading === null) {
                    continue;
                }

                $chunks[] = ['position' => count($chunks), 'heading' => $sectionHeading, 'text' => $text];
            }
        }

        return $chunks;
    }

    /**
     * @return list<string>
     */
    private function split(string $text): array
    {
        if (mb_strlen($text) <= $this->maxChars) {
            return [$text];
        }

        $pieces = [];
        $current = '';

        foreach (preg_split('/\n{2,}/', $text) ?: [$text] as $paragraph) {
            // A single paragraph longer than the limit is cut hard.
            foreach (mb_str_split($paragraph, $this->maxChars) as $part) {
                if ($current !== '' && mb_strlen($current) + mb_strlen($part) + 2 > $this->maxChars) {
                    $pieces[] = $current;
                    $current = '';
                }

                $current = $current === '' ? $part : $current."\n\n".$part;
            }
        }

        if ($current !== '') {
            $pieces[] = $current;
        }

        return $pieces;
    }
}
