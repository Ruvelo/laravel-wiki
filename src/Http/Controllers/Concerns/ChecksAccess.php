<?php

declare(strict_types=1);

namespace Ruvelo\Wiki\Http\Controllers\Concerns;

use Ruvelo\Wiki\Access\Access;
use Ruvelo\Wiki\Models\Page;
use Ruvelo\Wiki\Models\Space;

/**
 * @internal
 */
trait ChecksAccess
{
    /**
     * 404 if the user may not view it (so private pages don't reveal that
     * they exist), 403 if they may view it but not do $ability.
     */
    protected function authorizeWiki(string $ability, Page|Space $subject): void
    {
        $access = app(Access::class);
        $user = auth()->user();

        abort_unless($access->can($user, 'view', $subject), 404);
        abort_unless($ability === 'view' || $access->can($user, $ability, $subject), 403);
    }
}
