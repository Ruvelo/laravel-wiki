<?php

declare(strict_types=1);

namespace Ruvelo\Wiki\Access;

use Illuminate\Contracts\Auth\Authenticatable;

/**
 * Tells the wiki who a user is in your app's terms. Bind your own in a
 * service provider, or name it in `wiki.permissions.resolver`.
 */
interface PermissionResolver
{
    /**
     * Whether the user may see and change everything, spaces and
     * permissions included.
     */
    public function isAdmin(?Authenticatable $user): bool;

    /**
     * The roles or groups the user belongs to. Grants given to any of them
     * apply to the user.
     *
     * @return list<string>
     */
    public function roles(Authenticatable $user): array;
}
