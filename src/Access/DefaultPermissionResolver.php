<?php

declare(strict_types=1);

namespace Ruvelo\Wiki\Access;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\Gate;
use Traversable;

/**
 * Works with plain Laravel and with spatie/laravel-permission:
 *
 * - Admins are users who pass the `wiki-admin` gate. Without that gate,
 *   nobody is a wiki-wide admin (grant `admin` on a space instead).
 * - Roles come from the user model's `wikiRoles()` method when it has one,
 *   else from spatie/laravel-permission's `getRoleNames()` when that
 *   package is installed, else there are none.
 */
class DefaultPermissionResolver implements PermissionResolver
{
    public function isAdmin(?Authenticatable $user): bool
    {
        return $user !== null && Gate::has('wiki-admin') && Gate::forUser($user)->allows('wiki-admin');
    }

    public function roles(Authenticatable $user): array
    {
        if (method_exists($user, 'wikiRoles')) {
            return $this->strings($user->wikiRoles());
        }

        // spatie/laravel-permission, only if it is installed and in use.
        if (trait_exists('Spatie\\Permission\\Traits\\HasRoles') && method_exists($user, 'getRoleNames')) {
            return $this->strings($user->getRoleNames());
        }

        return [];
    }

    /**
     * @return list<string>
     */
    private function strings(mixed $roles): array
    {
        if ($roles instanceof Traversable) {
            $roles = iterator_to_array($roles, false);
        }

        if (! is_array($roles)) {
            return [];
        }

        return array_values(array_unique(array_map(strval(...), array_filter($roles, is_scalar(...)))));
    }
}
