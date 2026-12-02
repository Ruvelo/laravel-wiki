<?php

declare(strict_types=1);

namespace Ruvelo\Wiki\Console;

use Illuminate\Console\Command;
use Illuminate\Contracts\Auth\Authenticatable;
use Ruvelo\Wiki\Models\Page;
use Ruvelo\Wiki\Models\Space;
use Ruvelo\Wiki\Support\FrontMatter;
use Ruvelo\Wiki\Support\Grants;
use Ruvelo\Wiki\Wiki;

/**
 * Writes every page to {slug}.md with its title in front matter, so the
 * folder can be versioned, edited elsewhere, and read back by `wiki:import`.
 *
 * Exports every page by default (it runs on your server, as you). Pass
 * --as=<user> to export only what that user may view, e.g. to hand a copy to
 * someone, and --space to export one space.
 */
final class ExportCommand extends Command
{
    protected $signature = 'wiki:export
        {path : Folder to write the .md files to (created if missing)}
        {--force : Overwrite files that already exist}
        {--space= : Only pages in this space (its slug)}
        {--as= : Only pages this user (ID or email) may view}';

    protected $description = 'Export every page to a folder of Markdown files';

    public function handle(): int
    {
        $root = $this->pathArgument();

        if (! is_dir($root) && ! mkdir($root, 0777, true) && ! is_dir($root)) {
            $this->components->error("Couldn't create {$root}");

            return self::FAILURE;
        }

        $query = Page::query()->with('space:id,slug');

        if (is_string($this->option('space'))) {
            $space = Space::findByReference($this->option('space'));
            if ($space === null) {
                $this->components->error("There is no space “{$this->option('space')}”.");

                return self::FAILURE;
            }
            $query->inSpace($space);
        }

        if (is_string($this->option('as'))) {
            $id = Grants::userId($this->option('as'));
            $user = $id === null ? null : Wiki::userModel()::query()->find($id);
            if (! $user instanceof Authenticatable) {
                $this->components->error("No user with the ID or email “{$this->option('as')}”.");

                return self::FAILURE;
            }
            $query->visibleTo($user);
        }

        $written = $kept = 0;

        $query->orderBy('title')->lazy()->each(function (Page $page) use ($root, &$written, &$kept): void {
            $file = "{$root}/{$page->slug}.md";

            if (is_file($file) && ! $this->option('force')) {
                $kept++;
                $this->components->twoColumnDetail("{$page->slug}.md", '<fg=yellow>exists, kept (use --force)</>');

                return;
            }

            file_put_contents($file, FrontMatter::join(array_filter([
                'title' => $page->title,
                'space' => $page->space?->slug,
                'updated' => $page->updated_at->toIso8601String(),
            ], is_string(...)), $page->body));
            $written++;
        });

        $this->components->info("Wrote {$written} pages to {$root}".($kept ? ", kept {$kept} existing files." : '.'));

        return self::SUCCESS;
    }

    private function pathArgument(): string
    {
        $path = $this->argument('path');

        return is_string($path) ? rtrim($path, '/') : '';
    }
}
