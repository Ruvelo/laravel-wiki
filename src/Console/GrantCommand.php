<?php

declare(strict_types=1);

namespace Ruvelo\Wiki\Console;

use Illuminate\Console\Command;
use Ruvelo\Wiki\Models\Grant;
use Ruvelo\Wiki\Models\Page;
use Ruvelo\Wiki\Models\Space;
use Ruvelo\Wiki\Support\Grants;
use Ruvelo\Wiki\Wiki;

/**
 * Give or take away access to a space or a page.
 *
 *     php artisan wiki:grant hr edit --role=hr-team
 *     php artisan wiki:grant hr admin --user=ada@example.com
 *     php artisan wiki:grant page:salaries view --user=7 --user=12
 *     php artisan wiki:grant hr --revoke --role=hr-team
 */
final class GrantCommand extends Command
{
    protected $signature = 'wiki:grant
        {target : A space slug, or page:<slug or title>}
        {ability? : view, edit or admin}
        {--user=* : User IDs or emails}
        {--role=* : Role or group names}
        {--revoke : Take access away instead}';

    protected $description = 'Give users or roles access to a wiki space or page';

    public function handle(): int
    {
        $target = $this->argument('target');
        $target = is_string($target) ? $target : '';
        $subject = str_starts_with($target, 'page:') ? Wiki::find(substr($target, 5)) : Space::findByReference($target);

        if ($subject === null) {
            $this->components->error('There is no '.(str_starts_with($target, 'page:') ? 'page' : 'space')." “{$target}”.");

            return self::FAILURE;
        }

        $ability = $this->argument('ability');
        $revoke = (bool) $this->option('revoke');
        if (! $revoke && ! (is_string($ability) && isset(Grant::LEVELS[$ability]))) {
            $this->components->error('Give an ability: view, edit or admin.');

            return self::FAILURE;
        }

        $grantees = [];
        foreach ((array) $this->option('user') as $reference) {
            $id = Grants::userId((string) $reference);
            if ($id === null) {
                $this->components->error("No user with the ID or email “{$reference}”.");

                return self::FAILURE;
            }
            $grantees[] = [Grant::USER, $id, "user #{$id}"];
        }
        foreach ((array) $this->option('role') as $role) {
            $grantees[] = [Grant::ROLE, (string) $role, "role {$role}"];
        }

        if ($grantees === []) {
            $this->components->error('Say who: --user=<id or email> or --role=<name>.');

            return self::FAILURE;
        }

        [$type, $id] = Grants::subject($subject);
        $name = $subject instanceof Page ? "“{$subject->title}”" : "the {$subject->name} space";

        foreach ($grantees as [$granteeType, $granteeId, $label]) {
            if ($revoke) {
                Grants::revoke($type, $id, $granteeType, $granteeId);
                $this->components->info("Revoked {$label}’s access to {$name}.");
            } else {
                Grants::give($type, $id, $granteeType, $granteeId, (string) $ability);
                $this->components->info("{$label} can now {$ability} {$name}.");
            }
        }

        return self::SUCCESS;
    }
}
