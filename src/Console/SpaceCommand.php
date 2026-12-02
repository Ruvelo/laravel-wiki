<?php

declare(strict_types=1);

namespace Ruvelo\Wiki\Console;

use Illuminate\Console\Command;
use Illuminate\Support\Str;
use Ruvelo\Wiki\Models\Grant;
use Ruvelo\Wiki\Models\Space;

/**
 * List, create, change and delete spaces.
 *
 *     php artisan wiki:space list
 *     php artisan wiki:space create "HR" --visibility=private --description="People stuff"
 *     php artisan wiki:space update hr --visibility=members
 *     php artisan wiki:space show hr
 *     php artisan wiki:space delete hr
 */
final class SpaceCommand extends Command
{
    protected $signature = 'wiki:space
        {action=list : list, show, create, update or delete}
        {space? : The space slug (or, for create, its name)}
        {--name= : A new name}
        {--visibility= : public, members or private}
        {--description= : A short description}';

    protected $description = 'Manage wiki spaces';

    public function handle(): int
    {
        $action = $this->argument('action');
        $action = is_string($action) ? $action : 'list';
        $reference = $this->argument('space');
        $reference = is_string($reference) ? $reference : '';

        if ($action === 'list') {
            return $this->list();
        }

        if ($reference === '') {
            $this->components->error("Name the space: php artisan wiki:space {$action} <space>");

            return self::FAILURE;
        }

        $visibility = $this->option('visibility');
        $visibility = is_string($visibility) ? $visibility : null;
        if ($visibility !== null && ! in_array($visibility, Space::VISIBILITIES, true)) {
            $this->components->error('Visibility must be public, members or private.');

            return self::FAILURE;
        }

        if ($action === 'create') {
            $slug = Str::slug($reference);
            if ($slug === '' || Space::query()->where('slug', $slug)->exists()) {
                $this->components->error($slug === '' ? 'The name needs a letter or a number.' : "The space “{$slug}” already exists.");

                return self::FAILURE;
            }

            $space = Space::query()->create(array_filter([
                'name' => is_string($this->option('name')) ? $this->option('name') : $reference,
                'slug' => $slug,
                'visibility' => $visibility ?? Space::PUBLIC,
                'description' => $this->option('description'),
            ], fn (mixed $value): bool => $value !== null));
            $this->components->info("Created {$space->name} ({$space->slug}), {$space->visibility}.");

            return self::SUCCESS;
        }

        $space = Space::findByReference($reference);
        if ($space === null) {
            $this->components->error("There is no space “{$reference}”.");

            return self::FAILURE;
        }

        return match ($action) {
            'show' => $this->show($space),
            'update' => $this->update($space, $visibility),
            'delete' => $this->delete($space),
            default => $this->unknown($action),
        };
    }

    private function list(): int
    {
        $this->table(['Slug', 'Name', 'Visibility', 'Pages', 'Grants'], Space::query()->withCount('pages')->orderBy('name')->get()->map(fn (Space $space): array => [
            $space->slug.($space->isDefault() ? ' (default)' : ''),
            $space->name,
            $space->visibility,
            $space->pages_count,
            $space->grants()->count(),
        ])->all());

        return self::SUCCESS;
    }

    private function show(Space $space): int
    {
        $this->components->twoColumnDetail('Name', $space->name);
        $this->components->twoColumnDetail('Slug', $space->slug);
        $this->components->twoColumnDetail('Visibility', $space->visibility);
        $this->components->twoColumnDetail('Pages', (string) $space->pages()->count());

        $grants = $space->grants()->get();
        $this->newLine();
        $this->line($grants->isEmpty() ? '  No grants.' : '  Grants:');
        foreach ($grants as $grant) {
            /** @var Grant $grant */
            $this->components->twoColumnDetail($grant->granteeLabel(), $grant->ability);
        }

        return self::SUCCESS;
    }

    private function update(Space $space, ?string $visibility): int
    {
        $space->fill(array_filter([
            'name' => $this->option('name'),
            'visibility' => $visibility,
            'description' => $this->option('description'),
        ], fn (mixed $value): bool => is_string($value)))->save();

        $this->components->info("{$space->name} is now {$space->visibility}.");

        return self::SUCCESS;
    }

    private function delete(Space $space): int
    {
        if ($space->isDefault()) {
            $this->components->error('The default space can’t be deleted.');

            return self::FAILURE;
        }

        if ($space->pages()->exists()) {
            $this->components->error('Move or delete its pages first (wiki:move).');

            return self::FAILURE;
        }

        $space->delete();
        $this->components->info("Deleted {$space->name}.");

        return self::SUCCESS;
    }

    private function unknown(string $action): int
    {
        $this->components->error("Unknown action “{$action}”: use list, show, create, update or delete.");

        return self::FAILURE;
    }
}
