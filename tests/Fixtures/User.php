<?php

declare(strict_types=1);

namespace Ruvelo\Wiki\Tests\Fixtures;

use Illuminate\Foundation\Auth\User as Authenticatable;

class User extends Authenticatable
{
    protected $table = 'users';

    protected $guarded = [];

    /**
     * Roles for the wiki's default permission resolver; not stored.
     *
     * @var list<string>
     */
    public array $roles = [];

    /**
     * @return list<string>
     */
    public function wikiRoles(): array
    {
        return $this->roles;
    }
}
