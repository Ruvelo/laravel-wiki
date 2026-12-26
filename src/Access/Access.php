<?php

declare(strict_types=1);

namespace Ruvelo\Wiki\Access;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Collection;
use Ruvelo\Wiki\Models\Grant;
use Ruvelo\Wiki\Models\Page;
use Ruvelo\Wiki\Models\Space;
use Ruvelo\Wiki\Wiki;

/**
 * Who may view, edit and administer which spaces and pages.
 *
 * A page is viewable when its effective visibility allows it (the stricter
 * of its space's and its own: public for everyone, members for signed-in
 * users, private for nobody), or when the user, or one of their roles, has
 * a grant on the page or on its space. Grants on a space cover every page in
 * it. Abilities include the ones below them: admin > edit > view.
 *
 * Editing a page you can view in a public or members space needs the
 * `wiki-edit` gate, as it always has; in a private space, or without that
 * gate, an `edit` grant is what lets you. Admins (the `wiki-admin` gate)
 * pass every check.
 */
class Access
{
    /** @var array<string, int> */
    private const RANK = [Space::PUBLIC => 0, Space::MEMBERS => 1, Space::PRIVATE => 2];

    /** @var array<string, list<array{string, string}>> */
    private array $granteeCache = [];

    /** @var array<string, bool> */
    private array $adminCache = [];

    public function __construct(private readonly PermissionResolver $resolver) {}

    public function isAdmin(?Authenticatable $user): bool
    {
        if ($user === null) {
            return false;
        }

        return $this->adminCache[$this->key($user)] ??= $this->resolver->isAdmin($user);
    }

    /**
     * May the user do $ability (view, edit or admin) on the page or space?
     */
    public function can(?Authenticatable $user, string $ability, Page|Space $subject): bool
    {
        if (! isset(Grant::LEVELS[$ability])) {
            return false;
        }

        if ($this->isAdmin($user)) {
            return true;
        }

        [$space, $page] = $subject instanceof Page ? [$this->spaceOf($subject), $subject] : [$subject, null];

        $visibility = $this->effectiveVisibility($space, $page);
        $level = $this->level($user, $space, $page);

        $canView = $level >= Grant::LEVELS[Grant::VIEW]
            || $visibility === Space::PUBLIC
            || ($visibility === Space::MEMBERS && $user !== null);

        return match ($ability) {
            Grant::VIEW => $canView,
            Grant::EDIT => $user !== null && (
                $level >= Grant::LEVELS[Grant::EDIT]
                || ($canView && $visibility !== Space::PRIVATE && Wiki::canEdit($user))
            ),
            default => $level >= Grant::LEVELS[Grant::ADMIN],
        };
    }

    /**
     * May the user delete the page? Deleting removes its whole history, so
     * with `wiki.delete_requires_admin` it takes `admin` on the page (or
     * its space, or the `wiki-admin` gate); otherwise `edit`, as before.
     */
    public function canDelete(?Authenticatable $user, Page $page): bool
    {
        return $this->can($user, config('wiki.delete_requires_admin', false) ? Grant::ADMIN : Grant::EDIT, $page);
    }

    /**
     * Whether the user could edit anything at all: the `wiki-edit` gate, or
     * an edit grant somewhere. Guards the editing routes before the page is
     * checked.
     */
    public function mayEditSomething(?Authenticatable $user): bool
    {
        if ($user === null) {
            return false;
        }

        if ($this->isAdmin($user) || Wiki::canEdit($user)) {
            return true;
        }

        return $this->grantsFor($user)->whereIn('ability', [Grant::EDIT, Grant::ADMIN])->exists();
    }

    /**
     * The stricter of the space's visibility and the page's own.
     */
    public function effectiveVisibility(Space $space, ?Page $page = null): string
    {
        $visibility = $space->visibility;
        $own = $page?->visibility;

        if (is_string($own) && isset(self::RANK[$own]) && self::RANK[$own] > (self::RANK[$visibility] ?? 2)) {
            return $own;
        }

        return isset(self::RANK[$visibility]) ? $visibility : Space::PRIVATE;
    }

    /**
     * Limit a page query to the pages the user may view, in SQL, so lists,
     * search and counts stay correct and paginate.
     *
     * @template TPage of Page
     *
     * @param  Builder<TPage>  $query
     */
    public function constrainPages(Builder $query, ?Authenticatable $user): void
    {
        if ($this->isAdmin($user)) {
            return;
        }

        $spaces = (new Space)->getTable();
        $open = $user === null ? [Space::PUBLIC] : [Space::PUBLIC, Space::MEMBERS];
        $spaceColumn = $query->qualifyColumn('space_id');
        $visibilityColumn = $query->qualifyColumn('visibility');

        $query->where(function (Builder $where) use ($spaces, $open, $user, $spaceColumn, $visibilityColumn, $query): void {
            $where->where(function (Builder $baseline) use ($spaces, $open, $spaceColumn, $visibilityColumn): void {
                $baseline->whereIn($spaceColumn, fn (QueryBuilder $sub) => $sub->from($spaces)->select('id')->whereIn('visibility', $open))
                    ->where(fn (Builder $own) => $own->whereNull($visibilityColumn)->orWhereIn($visibilityColumn, $open));
            });

            if ($user !== null) {
                $where->orWhereIn($query->qualifyColumn('id'), $this->grantedSubjects($user, Grant::PAGE))
                    ->orWhereIn($spaceColumn, $this->grantedSubjects($user, Grant::SPACE));
            }
        });
    }

    /**
     * Limit a space query to the spaces the user may open.
     *
     * @template TSpace of Space
     *
     * @param  Builder<TSpace>  $query
     */
    public function constrainSpaces(Builder $query, ?Authenticatable $user): void
    {
        if ($this->isAdmin($user)) {
            return;
        }

        $open = $user === null ? [Space::PUBLIC] : [Space::PUBLIC, Space::MEMBERS];

        $query->where(function (Builder $where) use ($open, $user, $query): void {
            $where->whereIn($query->qualifyColumn('visibility'), $open);

            if ($user !== null) {
                $where->orWhereIn($query->qualifyColumn('id'), $this->grantedSubjects($user, Grant::SPACE));
            }
        });
    }

    /**
     * Spaces the user may create pages in.
     *
     * @return Collection<int, Space>
     */
    public function editableSpaces(?Authenticatable $user): Collection
    {
        return Space::query()->visibleTo($user)->orderBy('name')->get()
            ->filter(fn (Space $space): bool => $this->can($user, Grant::EDIT, $space))
            ->values();
    }

    /**
     * The (type, id) pairs grants can name for this user: the user and
     * each of their roles.
     *
     * @return list<array{string, string}>
     */
    public function grantees(Authenticatable $user): array
    {
        return $this->granteeCache[$this->key($user)] ??= [
            [Grant::USER, (string) $user->getAuthIdentifier()],
            ...array_map(fn (string $role): array => [Grant::ROLE, $role], $this->resolver->roles($user)),
        ];
    }

    /**
     * Forget cached roles and admin checks, e.g. after changing a user's
     * roles in a long-running worker.
     */
    public function flush(): void
    {
        $this->granteeCache = [];
        $this->adminCache = [];
    }

    private function level(?Authenticatable $user, Space $space, ?Page $page): int
    {
        if ($user === null) {
            return 0;
        }

        $abilities = $this->grantsFor($user)
            ->where(function (Builder $subject) use ($space, $page): void {
                $subject->where(fn (Builder $q) => $q->where('subject_type', Grant::SPACE)->where('subject_id', $space->id));

                if ($page?->exists) {
                    $subject->orWhere(fn (Builder $q) => $q->where('subject_type', Grant::PAGE)->where('subject_id', $page->id));
                }
            })
            ->pluck('ability')
            ->all();

        return array_reduce($abilities, fn (int $max, mixed $ability): int => max($max, Grant::LEVELS[$ability] ?? 0), 0);
    }

    /**
     * @return Builder<Grant>
     */
    private function grantsFor(Authenticatable $user): Builder
    {
        $grantees = $this->grantees($user);

        return Grant::query()->where(function (Builder $where) use ($grantees): void {
            foreach ($grantees as [$type, $id]) {
                $where->orWhere(fn (Builder $q) => $q->where('grantee_type', $type)->where('grantee_id', $id));
            }
        });
    }

    private function grantedSubjects(Authenticatable $user, string $type): QueryBuilder
    {
        return $this->grantsFor($user)->where('subject_type', $type)->select('subject_id')->toBase();
    }

    private function spaceOf(Page $page): Space
    {
        $space = $page->space_id === null ? null : $page->space;

        // A page not saved yet, or (should never happen) with no space.
        return $space ?? Space::default();
    }

    private function key(Authenticatable $user): string
    {
        return $user::class.':'.$user->getAuthIdentifier();
    }
}
