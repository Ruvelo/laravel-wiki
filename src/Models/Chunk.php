<?php

declare(strict_types=1);

namespace Ruvelo\Wiki\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A passage of a page with its embedding, for AI search by meaning. Only
 * filled when `wiki.ai.embeddings.enabled` is on.
 *
 * @property int $id
 * @property int $page_id
 * @property int $position
 * @property string|null $heading
 * @property string $text
 * @property string $hash
 * @property list<float>|null $embedding
 * @property string|null $model
 */
class Chunk extends Model
{
    protected $fillable = ['page_id', 'position', 'heading', 'text', 'hash', 'embedding', 'model'];

    protected $casts = ['embedding' => 'array'];

    public function getTable(): string
    {
        return config('wiki.table_prefix', 'wiki_').'chunks';
    }

    /**
     * @return BelongsTo<Page, $this>
     */
    public function page(): BelongsTo
    {
        return $this->belongsTo(Page::class);
    }
}
