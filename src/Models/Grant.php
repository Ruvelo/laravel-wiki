<?php

declare(strict_types=1);

namespace Ruvelo\Wiki\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use InvalidArgumentException;
use Ruvelo\Wiki\Wiki;

/**
 * Gives a user, or everyone with a role, an ability on a space or a page.
 * Abilities include the ones below them: admin > edit > view.
 *
 * @property int $id
 * @property string $subject_type
 * @property int $subject_id
 * @property string $grantee_type
 * @property string $grantee_id
 * @property string $ability
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
class Grant extends Model
{
    public const SPACE = 'space';

    public const PAGE = 'page';

    public const USER = 'user';

    public const ROLE = 'role';

    public const VIEW = 'view';

    public const EDIT = 'edit';

    public const ADMIN = 'admin';

    /** @var array<string, int> */
    public const LEVELS = [self::VIEW => 1, self::EDIT => 2, self::ADMIN => 3];

    protected $fillable = ['subject_type', 'subject_id', 'grantee_type', 'grantee_id', 'ability'];

    protected static function booted(): void
    {
        static::saving(function (Grant $grant): void {
            if (! isset(self::LEVELS[$grant->ability])) {
                throw new InvalidArgumentException("Unknown ability “{$grant->ability}”: use view, edit or admin.");
            }
            if (! in_array($grant->grantee_type, [self::USER, self::ROLE], true)) {
                throw new InvalidArgumentException("Unknown grantee type “{$grant->grantee_type}”: use user or role.");
            }
            if (! in_array($grant->subject_type, [self::SPACE, self::PAGE], true)) {
                throw new InvalidArgumentException("Unknown subject type “{$grant->subject_type}”: use space or page.");
            }
        });
    }

    public function getTable(): string
    {
        return config('wiki.table_prefix', 'wiki_').'grants';
    }

    public function level(): int
    {
        return self::LEVELS[$this->ability] ?? 0;
    }

    /**
     * Who the grant is for, for display: the user's name, or "role: editors".
     */
    public function granteeLabel(): string
    {
        if ($this->grantee_type === self::ROLE) {
            return "role: {$this->grantee_id}";
        }

        $user = Wiki::userModel()::query()->find($this->grantee_id);
        $name = $user?->getAttribute(config('wiki.user_name_attribute', 'name'));

        return is_string($name) && $name !== '' ? "{$name} (#{$this->grantee_id})" : "user #{$this->grantee_id}";
    }
}
