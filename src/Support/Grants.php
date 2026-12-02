<?php

declare(strict_types=1);

namespace Ruvelo\Wiki\Support;

use Ruvelo\Wiki\Access\Access;
use Ruvelo\Wiki\Models\Grant;
use Ruvelo\Wiki\Models\Page;
use Ruvelo\Wiki\Models\Space;
use Ruvelo\Wiki\Wiki;

/**
 * Giving and taking away access, shared by the UI, the commands and the
 * PHP API (Wiki::grant(), Wiki::revoke()).
 *
 * @internal
 */
final class Grants
{
    /**
     * Give (or change) a grant. One grant per grantee per space or page: a
     * new ability replaces the old one.
     */
    public static function give(string $subjectType, int $subjectId, string $granteeType, string $granteeId, string $ability): Grant
    {
        $grant = Grant::query()->updateOrCreate(
            ['subject_type' => $subjectType, 'subject_id' => $subjectId, 'grantee_type' => $granteeType, 'grantee_id' => $granteeId],
            ['ability' => $ability],
        );

        app(Access::class)->flush();

        return $grant;
    }

    public static function revoke(string $subjectType, int $subjectId, string $granteeType, string $granteeId): int
    {
        $deleted = (int) Grant::query()
            ->where(['subject_type' => $subjectType, 'subject_id' => $subjectId, 'grantee_type' => $granteeType, 'grantee_id' => $granteeId])
            ->delete();

        app(Access::class)->flush();

        return $deleted;
    }

    /**
     * @return array{string, int}
     */
    public static function subject(Page|Space $subject): array
    {
        return [$subject instanceof Page ? Grant::PAGE : Grant::SPACE, (int) $subject->getKey()];
    }

    /**
     * The id of a user given by id or email.
     */
    public static function userId(string $reference): ?string
    {
        $model = Wiki::userModel();

        // Don't compare an email with an integer key: Postgres would refuse.
        $user = ctype_digit($reference) || (new $model)->getKeyType() !== 'int' ? $model::query()->find($reference) : null;

        if ($user === null && str_contains($reference, '@')) {
            $user = $model::query()->where('email', $reference)->first();
        }

        return $user === null ? null : (string) $user->getKey();
    }
}
