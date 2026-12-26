<?php

declare(strict_types=1);

namespace Ruvelo\Wiki;

use Closure;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Gate;
use League\CommonMark\Environment\Environment;
use Ruvelo\Wiki\Access\Access;
use Ruvelo\Wiki\Ai\Answer;
use Ruvelo\Wiki\Ai\AskWiki;
use Ruvelo\Wiki\Exceptions\EditConflict;
use Ruvelo\Wiki\Exceptions\InvalidTitle;
use Ruvelo\Wiki\Exceptions\PageAlreadyExists;
use Ruvelo\Wiki\Markdown\Renderer;
use Ruvelo\Wiki\Models\Page;
use Ruvelo\Wiki\Models\Space;

/**
 * The wiki's public PHP API.
 *
 *     Wiki::write('Release notes', $markdown, 'Imported from GitHub', $user);
 *     Wiki::find('Release notes')?->html();
 *     Wiki::search('deploy')->limit(5)->get();
 */
final class Wiki
{
    /** @var list<Closure(Environment): void> */
    private static array $markdownExtenders = [];

    /**
     * Find a page by its title or its slug.
     */
    public static function find(string $titleOrSlug): ?Page
    {
        $slug = Page::slugFor($titleOrSlug);

        return $slug === '' ? null : Page::query()->where('slug', $slug)->first();
    }

    /**
     * Create a page. Fails if one with the same title already exists.
     *
     * @throws InvalidTitle
     * @throws PageAlreadyExists
     */
    public static function create(string $title, string $body = '', ?string $summary = 'Created page', ?Authenticatable $author = null, Space|string|null $space = null): Page
    {
        $page = Page::draft($title, self::space($space));
        $page->commit($title, $body, $summary, $author);

        return $page;
    }

    /**
     * Create the page, or save a new version of it. Saving identical content
     * again records nothing.
     *
     * Pass the revision you last read as $basedOn to be refused with an
     * EditConflict if someone has saved the page since.
     *
     * A new page goes to $space (a Space or its slug), or the default space.
     * An existing page stays where it is.
     *
     * @throws InvalidTitle
     * @throws EditConflict
     */
    public static function write(string $title, string $body, ?string $summary = null, ?Authenticatable $author = null, ?int $basedOn = null, Space|string|null $space = null): Page
    {
        $page = self::find($title) ?? Page::draft($title, self::space($space));

        if (! $page->isUnchanged($title, $body)) {
            $page->commit($title, $body, $summary ?? ($page->exists ? null : 'Created page'), $author, $basedOn);
        }

        return $page;
    }

    /**
     * Pages whose title or body contains the text, title matches first.
     *
     * @return Builder<Page>
     */
    public static function search(string $text): Builder
    {
        return Page::query()->matching($text);
    }

    /**
     * May the user view, edit or administer the page or space? Guests are null.
     *
     *     Wiki::can($user, 'view', Wiki::find('Salaries'));
     */
    public static function can(?Authenticatable $user, string $ability, Page|Space $subject): bool
    {
        return app(Access::class)->can($user, $ability, $subject);
    }

    /**
     * May the user delete the page: `edit` on it, or `admin` when
     * `wiki.delete_requires_admin` is on.
     */
    public static function canDelete(?Authenticatable $user, Page $page): bool
    {
        return app(Access::class)->canDelete($user, $page);
    }

    /**
     * Give a user or a role an ability (view, edit or admin) on a space or a
     * page, replacing any ability they had there.
     *
     *     Wiki::grant(Space::findByReference('hr'), 'edit', role: 'hr-team');
     *     Wiki::grant($page, 'view', user: $user);
     */
    public static function grant(Page|Space $subject, string $ability, Authenticatable|int|string|null $user = null, ?string $role = null): Models\Grant
    {
        [$type, $id] = Support\Grants::subject($subject);
        [$granteeType, $granteeId] = self::grantee($user, $role);

        return Support\Grants::give($type, $id, $granteeType, $granteeId, $ability);
    }

    /**
     * Take back what a user or role was granted on a space or page.
     */
    public static function revoke(Page|Space $subject, Authenticatable|int|string|null $user = null, ?string $role = null): void
    {
        [$type, $id] = Support\Grants::subject($subject);
        [$granteeType, $granteeId] = self::grantee($user, $role);

        Support\Grants::revoke($type, $id, $granteeType, $granteeId);
    }

    /**
     * Find a page by title or slug, only if the user may view it.
     */
    public static function findFor(string $titleOrSlug, ?Authenticatable $user): ?Page
    {
        $page = self::find($titleOrSlug);

        return $page !== null && self::can($user, 'view', $page) ? $page : null;
    }

    /**
     * "Ask the wiki": answer a question from the pages the user may view,
     * with citations. Needs `wiki.ai.api_key`.
     *
     *     $answer = Wiki::ask('How do refunds work?', $user);
     *     $answer->text; $answer->citations;
     *
     * @throws Ai\AiException
     */
    public static function ask(string $question, ?Authenticatable $user): Answer
    {
        return app(AskWiki::class)->ask($question, $user);
    }

    /**
     * Whether "Ask the wiki" is configured: on, with an API key.
     */
    public static function aiEnabled(): bool
    {
        return (bool) config('wiki.ai.enabled', true) && filled(config('wiki.ai.api_key'));
    }

    /**
     * Markdown to safe HTML, with [[wiki links]] resolved.
     */
    public static function render(string $markdown): string
    {
        return app(Renderer::class)->render($markdown);
    }

    /**
     * Customise the Markdown pipeline: add CommonMark extensions, parsers or
     * renderers. Call it from a service provider's boot method.
     *
     *     Wiki::extendMarkdown(fn (Environment $env) => $env->addExtension(new FootnoteExtension));
     *
     * @param  Closure(Environment): void  $callback
     */
    public static function extendMarkdown(Closure $callback): void
    {
        self::$markdownExtenders[] = $callback;
        app(Renderer::class)->reset();
    }

    /**
     * @internal
     *
     * @return list<Closure(Environment): void>
     */
    public static function markdownExtenders(): array
    {
        return self::$markdownExtenders;
    }

    /**
     * Whether the user may create, edit, delete and restore pages.
     *
     * Define a `wiki-edit` gate to decide; without one, any signed-in user can.
     */
    public static function canEdit(?Authenticatable $user = null): bool
    {
        $user ??= auth()->user();

        if (Gate::has('wiki-edit')) {
            return Gate::forUser($user)->allows('wiki-edit');
        }

        return $user !== null;
    }

    /**
     * @return array{string, string}
     */
    private static function grantee(Authenticatable|int|string|null $user, ?string $role): array
    {
        if (($user === null) === ($role === null)) {
            throw new \InvalidArgumentException('Pass either a user or a role.');
        }

        return $role !== null
            ? [Models\Grant::ROLE, $role]
            : [Models\Grant::USER, (string) ($user instanceof Authenticatable ? $user->getAuthIdentifier() : $user)];
    }

    /**
     * @throws \InvalidArgumentException for a slug that names no space
     */
    private static function space(Space|string|null $space): ?Space
    {
        if ($space === null || $space instanceof Space) {
            return $space;
        }

        return Space::findByReference($space) ?? throw new \InvalidArgumentException("There is no space “{$space}”.");
    }

    /**
     * @return class-string<Model>
     */
    public static function userModel(): string
    {
        return config('wiki.user_model')
            ?? config('auth.providers.users.model')
            ?? 'App\\Models\\User';
    }

    /**
     * Forget registered extensions. For tests and long-running workers.
     */
    public static function flush(): void
    {
        self::$markdownExtenders = [];
        app(Renderer::class)->reset();
    }
}
