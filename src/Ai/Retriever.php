<?php

declare(strict_types=1);

namespace Ruvelo\Wiki\Ai;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Builder;
use Ruvelo\Wiki\Models\Page;

/**
 * Picks the passages a question should be answered from, only ever from
 * pages the user may view.
 *
 * First the wiki's own full-text search: pages containing the question's
 * words, ranked by how often and where (title matches weigh more), then the
 * best passages of the best pages. With embeddings on, the passages closest
 * in meaning are added.
 *
 * @internal
 */
final class Retriever
{
    /** Common words that would match every page. */
    private const STOPWORDS = [
        'the', 'and', 'for', 'are', 'but', 'not', 'you', 'all', 'any', 'can', 'had', 'her', 'was', 'one', 'our', 'out',
        'has', 'have', 'how', 'its', 'may', 'who', 'what', 'when', 'where', 'which', 'why', 'with', 'this', 'that',
        'there', 'their', 'they', 'them', 'then', 'than', 'from', 'into', 'about', 'does', 'did', 'doing', 'should',
        'would', 'could', 'will', 'your', 'yours', 'we', 'is', 'do', 'to', 'of', 'in', 'on', 'at', 'an', 'a', 'it',
        'be', 'by', 'or', 'as', 'if', 'so', 'me', 'my', 'i', 'get', 'got', 'need', 'tell', 'please', 'explain', 'wiki',
    ];

    /** Pages read from the database before ranking. */
    private const CANDIDATES = 60;

    public function __construct(
        private readonly Chunker $chunker,
        private readonly ?EmbeddingIndex $embeddings = null,
    ) {}

    /**
     * @return list<array{page: Page, passages: list<array{heading: string|null, text: string}>}>
     */
    public function retrieve(string $question, ?Authenticatable $user): array
    {
        $maxPages = max(1, (int) config('wiki.ai.max_pages', 5));
        $maxChunks = max(1, (int) config('wiki.ai.max_chunks', 8));
        $budget = max(1000, (int) config('wiki.ai.max_context_chars', 24000));

        $terms = self::terms($question);
        $scores = []; // "pageId:position" => score
        /** @var array<int, Page> $pages */
        $pages = [];
        /** @var array<int, list<array{position: int, heading: string|null, text: string}>> $chunks */
        $chunks = [];

        foreach ($this->rankPages($terms, $user, $maxPages) as [$page, $pageScore]) {
            $pages[$page->id] = $page;
            $chunks[$page->id] = $this->chunker->chunks($page);

            foreach ($chunks[$page->id] as $chunk) {
                $hits = self::count(mb_strtolower(($chunk['heading'] ?? '').' '.$chunk['text']), $terms);
                // Every top page contributes its best passage, at least.
                $scores[$page->id.':'.$chunk['position']] = $hits + $pageScore / 100;
            }
        }

        if ($this->embeddings !== null) {
            foreach ($this->embeddings->nearest($question, $user, $maxChunks) as $hit) {
                $key = $hit['page_id'].':'.$hit['position'];
                // Cosine similarity is 0..1; put strong semantic matches up front.
                $scores[$key] = max($scores[$key] ?? 0, 10 * $hit['score']);

                if (! isset($pages[$hit['page_id']])) {
                    $page = Page::query()->visibleTo($user)->find($hit['page_id']);
                    if ($page !== null) {
                        $pages[$page->id] = $page;
                        $chunks[$page->id] = $this->chunker->chunks($page);
                    }
                }
            }
        }

        arsort($scores);

        $picked = [];
        $used = 0;
        foreach ($scores as $key => $score) {
            [$pageId, $position] = array_map(intval(...), explode(':', (string) $key));
            $chunk = $chunks[$pageId][$position] ?? null;

            if ($chunk === null || count($picked) >= $maxChunks) {
                continue;
            }

            $length = mb_strlen($chunk['text']);
            if ($picked !== [] && $used + $length > $budget) {
                continue;
            }

            $picked[] = [$pageId, $chunk];
            $used += $length;
        }

        // Group by page, pages in order of their best passage, passages in
        // page order so each source reads naturally.
        $sources = [];
        foreach ($picked as [$pageId, $chunk]) {
            $sources[$pageId][$chunk['position']] = ['heading' => $chunk['heading'], 'text' => $chunk['text']];
        }

        $result = [];
        foreach ($sources as $pageId => $passages) {
            ksort($passages);
            $result[] = ['page' => $pages[$pageId], 'passages' => array_values($passages)];
        }

        return $result;
    }

    /**
     * The question's meaningful words, lowercased and roughly stemmed
     * ("refunds" and "refunded" become "refund"), since they are matched
     * as substrings.
     *
     * @return list<string>
     */
    public static function terms(string $question): array
    {
        preg_match_all('/[\p{L}\p{N}][\p{L}\p{N}\'_-]*/u', mb_strtolower($question), $matches);

        $terms = array_filter(
            array_map(fn (string $word): string => self::stem(trim($word, "'-_")), $matches[0]),
            fn (string $word): bool => mb_strlen($word) >= 3 && ! in_array($word, self::STOPWORDS, true),
        );

        return array_slice(array_values(array_unique($terms)), 0, 12);
    }

    private static function stem(string $word): string
    {
        if (in_array($word, self::STOPWORDS, true) || mb_strlen($word) < 5) {
            return $word;
        }

        $stem = preg_replace('/(?:ies|es|s|ing|ed)$/u', '', $word) ?? $word;

        return mb_strlen($stem) >= 4 ? $stem : $word;
    }

    /**
     * @param  list<string>  $terms
     * @return list<array{Page, float}>
     */
    private function rankPages(array $terms, ?Authenticatable $user, int $limit): array
    {
        if ($terms === []) {
            return [];
        }

        $candidates = Page::query()
            ->visibleTo($user)
            ->where(function (Builder $where) use ($terms): void {
                foreach ($terms as $term) {
                    $like = '%'.strtr($term, ['!' => '!!', '%' => '!%', '_' => '!_']).'%';
                    $where->orWhereRaw("lower(title) like ? escape '!'", [$like])
                        ->orWhereRaw("lower(body) like ? escape '!'", [$like]);
                }
            })
            ->limit(self::CANDIDATES)
            ->get();

        $ranked = $candidates->map(function (Page $page) use ($terms): array {
            $title = mb_strtolower($page->title);
            $body = mb_strtolower($page->body);
            $score = 0.0;

            foreach ($terms as $term) {
                $score += (str_contains($title, $term) ? 5 : 0) + min(substr_count($body, $term), 10);
            }

            // Pages matching more of the question's words beat pages repeating one.
            $matched = count(array_filter($terms, fn (string $term): bool => str_contains($title, $term) || str_contains($body, $term)));

            return [$page, $score * $matched];
        })->sortByDesc(fn (array $ranked): float => $ranked[1])->values()->take($limit)->all();

        return array_values($ranked);
    }

    /**
     * @param  list<string>  $terms
     */
    private static function count(string $text, array $terms): int
    {
        $hits = 0;
        foreach ($terms as $term) {
            $hits += min(substr_count($text, $term), 5);
        }

        return $hits;
    }
}
