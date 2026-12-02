## ruvelo/laravel-wiki

A drop-in wiki: Markdown pages with `[[wiki links]]`, backlinks, a revision for every save, search, spaces with permissions, and "Ask the wiki" (AI answers with citations). Tables: `{prefix}pages`, `revisions`, `links`, `spaces`, `grants`, `chunks` (prefix `wiki_` by default), served under `/wiki`.

### Reading and writing pages

Use the static `Ruvelo\Wiki\Wiki` API. Every change goes through `Page::commit()` (which `Wiki::write()` and `Wiki::create()` call): it saves the page, records the revision, re-indexes links and fires `PageSaved`, in one transaction.

@verbatim
<code-snippet name="Write and read pages" lang="php">
use Ruvelo\Wiki\Wiki;

$page = Wiki::write('Release notes', $markdown, 'v2.0 notes', $user); // create or update; identical text records nothing
Wiki::create('Onboarding', $markdown, 'Created page', $user);          // throws PageAlreadyExists if the title is taken
$page = Wiki::find('Release notes');                                   // by title or slug, null if missing
Wiki::search('deploy')->visibleTo($user)->limit(5)->get();             // title matches first; scope to what $user may see
Wiki::write('Salaries', $markdown, 'Created page', $user, space: 'hr'); // a new page in the "hr" space
$page->html();                                                         // safe HTML, links resolved
$page->backlinks()->get();                                             // pages linking here
$page->outgoingLinks();                                                // slugs this page links to
</code-snippet>
@endverbatim

- To refuse a save when someone else saved first, pass the revision the edit started from: `Wiki::write($title, $body, $summary, $user, basedOn: $revisionId)` or `$page->commit($title, $body, $summary, $user, basedOn: $revisionId)`. It throws `EditConflict` (with `currentRevision`) instead of overwriting. Get the current one with `$page->currentRevisionId()`.
- Exceptions all extend `Ruvelo\Wiki\Exceptions\WikiException`: `EditConflict`, `PageAlreadyExists` (has `->page`), `InvalidTitle` (a title needs a letter or number).
- Slugs come from `Page::slugFor($title)`; never build them by hand. Renaming keeps the slug.

### Events

Listen to `Ruvelo\Wiki\Events\PageSaved` (`->page`, `->revision`, `->wasCreated()`) and `PageDeleted` (`->page`) rather than model events or observers on the wiki tables.

### Do not

- Do not insert or update `wiki_pages`, `wiki_revisions` or `wiki_links` directly, or call `Page::create()`/`$page->update()`: history, the link index and events would be skipped. Always go through `Wiki::write()`, `Wiki::create()` or `$page->commit()`.
- Do not render page Markdown yourself, or with `html_input` other than `escape` or with `allow_unsafe_links`: use `$page->html()` or `Wiki::render($markdown)`, which escape raw HTML and drop `javascript:` links. Add CommonMark extensions through `config('wiki.markdown.extensions')` or `Wiki::extendMarkdown(fn (Environment $env) => ...)` in a service provider.
- Do not check access with your own logic: use `Wiki::can($user, 'view'|'edit'|'admin', $pageOrSpace)` (or `$user->can('wiki.view', $page)`), and `Page::query()->visibleTo($user)` for lists. `Wiki::find()`, `Wiki::search()` and `$page->backlinks()` are unfiltered: they are for trusted code, so scope them before showing results to a user.
- Change who can edit by defining the `wiki-edit` gate; make someone a wiki-wide admin with the `wiki-admin` gate.

@verbatim
<code-snippet name="Who can edit" lang="php">
// AppServiceProvider::boot(). Without a gate, any signed-in user can edit.
Gate::define('wiki-edit', fn (User $user) => $user->is_admin);
</code-snippet>
@endverbatim

### Spaces and permissions

Every page is in a space (`Ruvelo\Wiki\Models\Space`; the default, slug `general`, is public). A space is `public` (everyone), `members` (signed-in users) or `private` (only grantees). A page's own `visibility` can only make it stricter. Grants give a user or a role `view`, `edit` or `admin` on a space (all its pages) or a page.

@verbatim
<code-snippet name="Spaces and grants" lang="php">
use Ruvelo\Wiki\Models\Space;
use Ruvelo\Wiki\Wiki;

$hr = Space::create(['name' => 'HR', 'slug' => 'hr', 'visibility' => Space::PRIVATE]);
Wiki::grant($hr, 'edit', role: 'hr-team');    // roles: User::wikiRoles(), else spatie/laravel-permission
Wiki::grant($page, 'view', user: $user);
Wiki::revoke($hr, role: 'hr-team');
Wiki::can($user, 'view', $page);
</code-snippet>
@endverbatim

Roles come from a `wikiRoles(): array` method on the user model, else spatie/laravel-permission's `getRoleNames()`, else none; replace the logic by binding `Ruvelo\Wiki\Access\PermissionResolver` (or `wiki.permissions.resolver`). Commands: `wiki:space`, `wiki:grant`, `wiki:move`.

### Ask the wiki (AI)

Off until `wiki.ai.api_key` (`WIKI_AI_KEY`) is set. `Wiki::ask($question, $user)` returns an `Answer` (`text`, `citations`, `sources`) built only from pages `$user` may view; it throws `Ruvelo\Wiki\Ai\AiException`. Providers: `anthropic` (default model `claude-opus-5-5`, via `anthropic-ai/sdk` when installed), `openai` (any OpenAI-compatible API, `wiki.ai.model` required), or a class implementing `Ruvelo\Wiki\Ai\Contracts\LanguageModel`. In tests, `Http::fake()` covers both built-in providers.

### The menu

The left-hand menu is an ordinary page, slug `sidebar` (config `wiki.sidebar`): `##` headings become groups and `[[links]]` become items. Edit it with `Wiki::write('Sidebar', ...)` like any page.

### JSON API

Off by default (`WIKI_API=true`). Under `/api/wiki` with `['api', 'auth:sanctum']`: `GET pages?q=&space=`, `GET pages/{slug}` (with `body`, `html`, `revision`, `links`, `backlinks`), `POST pages`, `PATCH pages/{slug}` (send `base_revision`; a newer save answers `409`), `DELETE pages/{slug}`, `GET pages/{slug}/revisions`, `POST pages/{slug}/revisions/{id}/restore`, `POST ask {question}`. Everything is limited to what the caller may view; writes need edit rights.

### MCP server for AI agents

With `laravel/mcp` installed and `WIKI_MCP=true`, agents get `search_pages`, `read_page`, `list_pages`, `recent_changes`, `ask_wiki` (when AI is configured) and the `wiki://pages/{slug}` resource, all limited to what the signed-in user may view, at `/mcp/wiki` (middleware `wiki.mcp.middleware`, `auth:sanctum` by default) or locally via `php artisan mcp:start wiki`. `write_page` exists only with `wiki.mcp.allow_writes` (`WIKI_MCP_WRITES=true`) and needs edit rights on the page or space.

### Config (`config/wiki.php`)

`path`, `domain`, `middleware`, `edit_middleware`, `home`, `sidebar`, `table_prefix`, `run_migrations`, `user_model`, `user_name_attribute`, `per_page`, `routes`, `api.*`, `mcp.*` (`enabled`, `path`, `middleware`, `local`, `local_user`, `allow_writes`), `markdown.extensions`, `markdown.options`, `spaces.default`, `spaces.default_name`, `permissions.resolver`, `ai.*`. Publish with `php artisan vendor:publish --tag=wiki-config`; views with `--tag=wiki-views`.

### Tests

Use the factory; it creates a real first revision and indexes links.

@verbatim
<code-snippet name="Wiki pages in tests" lang="php">
use Ruvelo\Wiki\Models\Page;

$page = Page::factory()->titled('Deploy guide')->linkingTo('Ops', 'Billing')->create();
$this->get(route('wiki.show', $page))->assertOk();
</code-snippet>
@endverbatim

Import a folder of Markdown with `php artisan wiki:import path/ --user=1` and export with `php artisan wiki:export storage/wiki`.
