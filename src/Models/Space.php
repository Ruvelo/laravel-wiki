<?php

declare(strict_types=1);

namespace Ruvelo\Wiki\Models;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Ruvelo\Wiki\Access\Access;

/**
 * A group of pages with its own visibility and permissions.
 *
 * @property int $id
 * @property string $name
 * @property string $slug
 * @property string|null $description
 * @property string $visibility
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
class Space extends Model
{
    /** Everyone, guests included. */
    public const PUBLIC = 'public';

    /** Signed-in users. */
    public const MEMBERS = 'members';

    /** Only users and roles granted access. */
    public const PRIVATE = 'private';

    public const VISIBILITIES = [self::PUBLIC, self::MEMBERS, self::PRIVATE];

    protected $fillable = ['name', 'slug', 'description', 'visibility'];

    protected $attributes = ['visibility' => self::PUBLIC];

    protected static function booted(): void
    {
        static::saving(function (Space $space): void {
            if (! in_array($space->visibility, self::VISIBILITIES, true)) {
                throw new InvalidArgumentException("Unknown visibility “{$space->visibility}”: use public, members or private.");
            }
        });

        static::deleting(function (Space $space): void {
            Grant::query()->where('subject_type', Grant::SPACE)->where('subject_id', $space->id)->delete();
        });
    }

    public function getTable(): string
    {
        return config('wiki.table_prefix', 'wiki_').'spaces';
    }

    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    /**
     * The space new pages go to when none is given, created on first use.
     */
    public static function default(): self
    {
        $slug = (string) config('wiki.spaces.default', 'general');

        return static::query()->firstOrCreate(
            ['slug' => $slug],
            ['name' => (string) config('wiki.spaces.default_name', 'General'), 'visibility' => self::PUBLIC],
        );
    }

    /**
     * A space by slug or name.
     */
    public static function findByReference(string $reference): ?self
    {
        return static::query()->where('slug', Str::slug($reference))->orWhere('slug', $reference)->first();
    }

    public function isDefault(): bool
    {
        return $this->slug === (string) config('wiki.spaces.default', 'general');
    }

    /**
     * @return HasMany<Page, $this>
     */
    public function pages(): HasMany
    {
        return $this->hasMany(Page::class);
    }

    /**
     * @return HasMany<Grant, $this>
     */
    public function grants(): HasMany
    {
        return $this->hasMany(Grant::class, 'subject_id')->where('subject_type', Grant::SPACE);
    }

    /**
     * Spaces the user may open: by visibility, or by a grant on the space.
     *
     * @param  Builder<static>  $query
     */
    public function scopeVisibleTo(Builder $query, ?Authenticatable $user): void
    {
        app(Access::class)->constrainSpaces($query, $user);
    }
}
