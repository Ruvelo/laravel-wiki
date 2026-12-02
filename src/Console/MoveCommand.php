<?php

declare(strict_types=1);

namespace Ruvelo\Wiki\Console;

use Illuminate\Console\Command;
use Ruvelo\Wiki\Models\Page;
use Ruvelo\Wiki\Models\Space;
use Ruvelo\Wiki\Wiki;

/**
 * Move pages to another space, and optionally set a page's own visibility.
 *
 *     php artisan wiki:move hr "Salaries" "Hiring"
 *     php artisan wiki:move hr "Salaries" --visibility=private
 *     php artisan wiki:move general "Office wifi" --visibility=inherit
 */
final class MoveCommand extends Command
{
    protected $signature = 'wiki:move
        {space : The space slug to move the pages to}
        {page* : Page titles or slugs}
        {--visibility= : Also set the page visibility: inherit, members or private}';

    protected $description = 'Move wiki pages to another space';

    public function handle(): int
    {
        $reference = $this->argument('space');
        $reference = is_string($reference) ? $reference : '';
        $space = Space::findByReference($reference);
        if ($space === null) {
            $this->components->error("There is no space “{$reference}”.");

            return self::FAILURE;
        }

        $visibility = $this->option('visibility');
        $visibility = is_string($visibility) ? $visibility : null;
        if ($visibility !== null && ! in_array($visibility, ['inherit', Space::MEMBERS, Space::PRIVATE], true)) {
            $this->components->error('Visibility must be inherit, members or private.');

            return self::FAILURE;
        }

        $status = self::SUCCESS;
        foreach ((array) $this->argument('page') as $reference) {
            $page = Wiki::find((string) $reference);
            if (! $page instanceof Page) {
                $this->components->error("There is no page “{$reference}”.");
                $status = self::FAILURE;

                continue;
            }

            $page->space()->associate($space);
            if ($visibility !== null) {
                $page->visibility = $visibility === 'inherit' ? null : $visibility;
            }
            $page->save();

            $this->components->info("Moved “{$page->title}” to {$space->name}.");
        }

        return $status;
    }
}
