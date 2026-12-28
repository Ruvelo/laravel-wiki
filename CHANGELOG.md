# Changelog

All notable changes to this project are documented here. The format follows
[Keep a Changelog](https://keepachangelog.com/en/1.1.0/), and the project uses
[Semantic Versioning](https://semver.org/).

## [Unreleased]

## [1.5.0] - 2026-12-28

### Added

- The wiki can sit inside your own layout, in your colours, with no views to publish: `WIKI_LAYOUT` and `WIKI_SECTION` (or the shared `RUVELO_LAYOUT` and `RUVELO_SECTION`) name your layout and its section, and the `--ruvelo-*` CSS variables carry your colours, font and radius. Without them nothing changes.

## [1.4.0] - 2026-12-26

### Added

- `delete_requires_admin` (off by default): deleting a page, which removes its whole history, takes `admin` (the `wiki-admin` gate, or an `admin` grant on the page or its space) instead of `edit`. Applies to the pages and the JSON API; the Delete button only shows to those who may use it. `Wiki::canDelete($user, $page)` and `Access::canDelete()`.
- `ai.embeddings.queue`: re-index saved pages on your queue (`true` or a queue name), through the new `Ruvelo\Wiki\Ai\IndexPageEmbeddings` job.
- Translations: every string the pages show is in `lang/en/wiki.php`, publishable with `--tag=wiki-lang`. English output is unchanged.
- The inline `<style>` and `<script>` tags carry the CSP nonce set with `Vite::useCspNonce()`.

### Changed

- With embeddings on, re-indexing a saved page no longer calls the embeddings API before the response: it runs after the response is sent (in the console, straight away, as before).
- The delete confirmation and a few `style` attributes moved out of inline attributes into the page's script and styles, so a strict Content Security Policy doesn't block them.
- CI runs the suite on MySQL 8.4, MariaDB 11 and PostgreSQL 17 as well as SQLite.

### Fixed

- Search was case-sensitive on PostgreSQL (its `like` is): "cron" didn't find "Cron jobs". It now uses `ilike` there, matching SQLite, MySQL and MariaDB.
- Ask the wiki failed with anthropic-ai/sdk 1.21 or later, which refuses a `timeout` request option next to a custom transporter. The timeout (`wiki.ai.timeout`) is now set only on the transport, as before.

## [1.3.0] - 2026-12-03

### Added

- **Spaces and permissions.** Pages live in spaces that are `public`, `members` (signed-in users) or `private`. A page can be made stricter than its space. Users and roles can be given `view`, `edit` or `admin` on a space or a page. Roles come from a `wikiRoles()` method on the user model, else spatie/laravel-permission when it is installed; wiki-wide admins pass the new `wiki-admin` gate; `wiki.permissions.resolver` takes your own `PermissionResolver`.
- Access is enforced everywhere: pages (a hidden page answers 404), page lists, the menu, search, recent changes, history, revisions, backlinks, `[[links]]` (a link to a hidden page looks like a link to a missing page, so its title doesn't leak), the JSON API, the MCP tools and resource, and Ask the wiki.
- Space menu in the header, space pages (`/wiki/_/spaces`), a space picker in the editor, and *Access* screens for space and page admins.
- Commands: `wiki:space` (list, show, create, update, delete), `wiki:grant` (give or revoke), `wiki:move` (move pages, set page visibility). `wiki:export --as=<user>` exports only what that user may read, `--space` one space; exports record each page's space and `wiki:import` honours it (or `--space`).
- PHP API: `Wiki::can()`, `Wiki::grant()`, `Wiki::revoke()`, `Wiki::findFor()`, the `Page::visibleTo($user)` and `inSpace()` scopes, and a `space` argument on `Wiki::create()` and `Wiki::write()`. Gates `wiki.view`, `wiki.edit` and `wiki.admin` for `@can` and policies.
- **Ask the wiki.** A question answered from the pages the asker may read, with numbered citations to them: at `/wiki/_/ask`, `POST /api/wiki/ask`, the `ask_wiki` MCP tool and `Wiki::ask()`. Retrieval uses the wiki's search, plus optional embeddings (any OpenAI-compatible `/embeddings` API; `wiki:embed` indexes existing pages). Answers come from Claude (`claude-opus-5-5` by default, through `anthropic-ai/sdk` when installed, else plain HTTP) or any OpenAI-compatible chat API, or your own `LanguageModel`. Off until `WIKI_AI_KEY` is set; signed-in users only unless `wiki.ai.allow_guests`.
- Config: `spaces.*`, `permissions.resolver`, `ai.*` (including `ai.token_type`: an Anthropic API key by default, or an OAuth access token).
- `space` in the JSON API's and MCP tools' page data; `space` filters on `GET /api/wiki/pages` and `list_pages`, and a `space` argument on `POST /api/wiki/pages` and `write_page`.

### Changed

- A new, additive migration: `{prefix}spaces`, `{prefix}grants` and `{prefix}chunks` tables and `space_id` and `visibility` columns on pages. Existing pages go into the default public space, *General*, so an upgraded wiki behaves as before. If you publish the migrations, publish again.
- Editing checks the page as well as the `wiki-edit` gate: in a private space only people given `edit` can edit, and an `edit` grant lets someone edit even if the gate would refuse.

### Fixed

- Ask the wiki through the Anthropic SDK failed on Laravel 12 ("Undefined array key laravel_data"): the SDK now sends its requests through Laravel's HTTP client as ordinary requests. Where the SDK can't start (an old php-http/discovery, or guzzlehttp/psr7 1.x without PSR-17 factories), the wiki uses plain HTTP instead.
- Search snippets no longer break escaped characters: searching "amp" highlighted the inside of `&amp;` and showed it as text.

### Changed

- CI tests PHP 8.5 too, and runs weekly; Dependabot opens one grouped pull request per ecosystem a month.

## [1.2.0] - 2026-10-08

### Added

- An MCP server, so AI agents (Claude Code, Claude Desktop, Cursor, ChatGPT...) can use the wiki as a knowledge source. Tools: `search_pages`, `read_page`, `list_pages` and `recent_changes`, plus every page as a `wiki://pages/{slug}` resource with slug completion. Over HTTP at `/mcp/wiki` behind `auth:sanctum`, or locally with `php artisan mcp:start wiki`. Optional: it needs `laravel/mcp` and `WIKI_MCP=true`.
- `write_page` for agents, off unless `wiki.mcp.allow_writes` is true. It needs the `wiki-edit` gate, records an edit summary, and refuses to overwrite a page the agent hasn't read or that changed since.
- `mcp.*` config keys: `enabled`, `path`, `middleware`, `local`, `local_user`, `allow_writes`.
- Laravel Boost guidelines (`resources/boost/guidelines/core.blade.php`): coding agents in apps using Boost learn the PHP API, the single write path, events, the JSON API, config, the Sidebar page and the test factory.
- `Wiki::write()` takes an optional `basedOn` revision and throws `EditConflict` instead of overwriting a newer save.

## [1.1.0] - 2026-10-08

### Added

- Docs-style layout: a left-hand menu, the page, and an "On this page" outline on the right. The menu is an editable page (`wiki.sidebar`, "Sidebar" by default), with an alphabetical list as the fallback.

### Fixed

- Guests opening an edit URL in an app without a `login` route (a fresh install, before a starter kit) got a 500. They now get a 403, or are sent to the login page when the app has one. `edit_middleware` now defaults to `[]`, since the wiki checks sign-in itself.

### Changed

- The demo is now the project's homepage; the separate website is gone, and the README is the documentation.

## [1.0.0] - 2026-10-08

First release.

### Added

- Markdown pages with `[[wiki links]]`, `[[Page|label]]`, `[[Page#Section]]` and `[[#Section]]`; red links for pages not written yet.
- "What links here" backlinks on every page.
- Revision history with collapsed line diffs and one-click restore.
- Edit-conflict protection: a save based on an old revision is refused, never silently overwrites.
- Side-by-side editor with a live preview.
- Search with highlighted snippets; an exact title jumps straight to the page.
- PHP API: `Wiki::write()`, `create()`, `find()`, `search()`, `render()`, `extendMarkdown()`.
- Opt-in JSON REST API for pages and revisions, with `409` conflict responses.
- `wiki:import` and `wiki:export` Artisan commands for folders of Markdown (Obsidian vaults, docs folders, GitHub wikis).
- `PageSaved` and `PageDeleted` events; `EditConflict`, `PageAlreadyExists` and `InvalidTitle` exceptions.
- `Page::factory()` for tests in host apps.
- Configurable CommonMark extensions and options.
- Ruvelo house style UI: light and dark, no build step, themable through CSS variables.

[Unreleased]: https://github.com/Ruvelo/laravel-wiki/compare/v1.5.0...HEAD
[1.5.0]: https://github.com/Ruvelo/laravel-wiki/compare/v1.4.0...v1.5.0
[1.4.0]: https://github.com/Ruvelo/laravel-wiki/compare/v1.3.0...v1.4.0
[1.3.0]: https://github.com/Ruvelo/laravel-wiki/compare/v1.2.0...v1.3.0
[1.2.0]: https://github.com/Ruvelo/laravel-wiki/compare/v1.1.0...v1.2.0
[1.1.0]: https://github.com/Ruvelo/laravel-wiki/compare/v1.0.0...v1.1.0
[1.0.0]: https://github.com/Ruvelo/laravel-wiki/releases/tag/v1.0.0
