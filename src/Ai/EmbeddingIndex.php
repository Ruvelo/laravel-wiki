<?php

declare(strict_types=1);

namespace Ruvelo\Wiki\Ai;

use Illuminate\Contracts\Auth\Authenticatable;
use Ruvelo\Wiki\Ai\Contracts\Embedder;
use Ruvelo\Wiki\Models\Chunk;
use Ruvelo\Wiki\Models\Page;

/**
 * Stores page passages with their embeddings and finds the closest ones to
 * a question, among the pages a user may view.
 *
 * Vectors are compared in PHP: fine for wikis of a few thousand passages.
 *
 * @internal
 */
final class EmbeddingIndex
{
    public function __construct(
        private readonly Embedder $embedder,
        private readonly Chunker $chunker,
    ) {}

    /**
     * (Re)index a page. Unchanged passages keep their vectors.
     *
     * @return int how many passages were embedded
     */
    public function index(Page $page): int
    {
        $chunks = $this->chunker->chunks($page);
        $model = $this->embedder->model();

        $existing = Chunk::query()->where('page_id', $page->id)->get()->keyBy('position');
        $stale = [];

        foreach ($chunks as $chunk) {
            $hash = hash('sha256', ($chunk['heading'] ?? '')."\n".$chunk['text']);
            $row = $existing->get($chunk['position']);

            if ($row === null || $row->hash !== $hash || $row->model !== $model || $row->embedding === null) {
                $stale[] = $chunk + ['hash' => $hash];
            }
        }

        Chunk::query()->where('page_id', $page->id)->where('position', '>=', count($chunks))->delete();

        if ($stale === []) {
            return 0;
        }

        $vectors = $this->embedder->embed(array_map(
            fn (array $chunk): string => trim($page->title.' — '.($chunk['heading'] ?? '')."\n\n".$chunk['text']),
            $stale,
        ));

        foreach ($stale as $i => $chunk) {
            Chunk::query()->updateOrCreate(
                ['page_id' => $page->id, 'position' => $chunk['position']],
                [
                    'heading' => $chunk['heading'],
                    'text' => $chunk['text'],
                    'hash' => $chunk['hash'],
                    'embedding' => $vectors[$i] ?? null,
                    'model' => $model,
                ],
            );
        }

        return count($stale);
    }

    /**
     * The passages closest in meaning to the question, from pages the user
     * may view, best first.
     *
     * @return list<array{page_id: int, position: int, score: float}>
     */
    public function nearest(string $question, ?Authenticatable $user, int $limit): array
    {
        $query = $this->embedder->embed([$question])[0] ?? [];

        if ($query === []) {
            return [];
        }

        $scored = [];

        Chunk::query()
            ->whereIn('page_id', Page::query()->visibleTo($user)->select('id'))
            ->where('model', $this->embedder->model())
            ->whereNotNull('embedding')
            ->select(['id', 'page_id', 'position', 'embedding'])
            ->lazyById(500)
            ->each(function (Chunk $chunk) use ($query, &$scored): void {
                $scored[] = [
                    'page_id' => $chunk->page_id,
                    'position' => $chunk->position,
                    'score' => self::cosine($query, $chunk->embedding ?? []),
                ];
            });

        usort($scored, fn (array $a, array $b): int => $b['score'] <=> $a['score']);

        return array_slice($scored, 0, $limit);
    }

    /**
     * @param  list<float>  $a
     * @param  list<float>  $b
     */
    public static function cosine(array $a, array $b): float
    {
        $dot = $na = $nb = 0.0;
        $n = min(count($a), count($b));

        for ($i = 0; $i < $n; $i++) {
            $dot += $a[$i] * $b[$i];
            $na += $a[$i] ** 2;
            $nb += $b[$i] ** 2;
        }

        return $na > 0 && $nb > 0 ? $dot / (sqrt($na) * sqrt($nb)) : 0.0;
    }
}
