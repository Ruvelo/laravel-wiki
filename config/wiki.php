<?php

declare(strict_types=1);

use Ruvelo\Wiki\Access\DefaultPermissionResolver;

return [

    /*
    |--------------------------------------------------------------------------
    | Name
    |--------------------------------------------------------------------------
    |
    | Shown in the header and in page titles.
    |
    */

    'name' => env('WIKI_NAME', 'Wiki'),

    /*
    |--------------------------------------------------------------------------
    | Your layout
    |--------------------------------------------------------------------------
    |
    | By default the wiki is a page of its own. Name one of your layouts
    | (e.g. `layouts.app`) and it sits inside that layout's `section`, under
    | your header and above your footer. Its styles go in `head_section` if
    | you name one, else at the top of the wiki. It takes your colours from
    | the --ruvelo-* CSS variables (see the README). The RUVELO_* settings
    | are shared by every Ruvelo package with pages.
    |
    */

    'layout' => [
        'view' => env('WIKI_LAYOUT', env('RUVELO_LAYOUT')),
        'section' => env('WIKI_SECTION', env('RUVELO_SECTION', 'content')),
        'head_section' => env('WIKI_HEAD_SECTION', env('RUVELO_HEAD_SECTION')),
    ],

    /*
    |--------------------------------------------------------------------------
    | Routing
    |--------------------------------------------------------------------------
    |
    | The wiki is served under `path` (e.g. /wiki). `middleware` wraps every
    | route; `edit_middleware` is added on top for creating, editing, deleting
    | and restoring. Editing always requires a signed-in user who passes the
    | `wiki-edit` gate; guests go to your `login` route if you have one.
    | Set `routes` to false to register your own.
    |
    */

    'routes' => true,

    'path' => env('WIKI_PATH', 'wiki'),

    'domain' => null,

    'middleware' => ['web'],

    'edit_middleware' => [],

    // Deleting a page removes it and its whole history. Set to true to let
    // only admins delete (the `wiki-admin` gate, or an `admin` grant on the
    // page or its space); editors can still edit and restore.
    'delete_requires_admin' => (bool) env('WIKI_DELETE_REQUIRES_ADMIN', false),

    /*
    |--------------------------------------------------------------------------
    | JSON API
    |--------------------------------------------------------------------------
    |
    | A REST API for pages and revisions under `prefix`, off by default.
    | Reads need `middleware`; writes also need the `wiki-edit` gate. The
    | default middleware expects Laravel Sanctum; use your own guard if not.
    |
    */

    'api' => [
        'enabled' => (bool) env('WIKI_API', false),
        'prefix' => 'api/wiki',
        'middleware' => ['api', 'auth:sanctum'],
    ],

    /*
    |--------------------------------------------------------------------------
    | MCP server (AI agents)
    |--------------------------------------------------------------------------
    |
    | Lets AI agents (Claude Code, Cursor, ChatGPT...) search and read the
    | wiki over the Model Context Protocol. Needs `composer require
    | laravel/mcp`; off by default.
    |
    | `path` is the HTTP endpoint, guarded by `middleware` (a token guard,
    | since agents can't hold a session); null turns it off. `local` is the
    | handle for `php artisan mcp:start {local}`, for agents on the same
    | machine; null turns it off. A local server has no signed-in user, so
    | set `local_user` (a user id) if it should write as someone.
    |
    | Writing is off unless `allow_writes` is true, and then still needs the
    | `wiki-edit` gate, like the web UI.
    |
    */

    'mcp' => [
        'enabled' => (bool) env('WIKI_MCP', false),
        'path' => 'mcp/wiki',
        'middleware' => ['auth:sanctum'],
        'local' => 'wiki',
        'local_user' => env('WIKI_MCP_USER'),
        'allow_writes' => (bool) env('WIKI_MCP_WRITES', false),
    ],

    /*
    |--------------------------------------------------------------------------
    | Spaces and permissions
    |--------------------------------------------------------------------------
    |
    | Pages live in spaces. A space is public (everyone, guests included),
    | members (signed-in users) or private (only users and roles granted
    | access). Pages can be made stricter than their space, and users or roles
    | can be granted view, edit or admin on a space or a page.
    |
    | `default` is the slug of the space new pages go to, created on first
    | use; upgraded wikis put every existing page there, public as before.
    |
    | `resolver` tells the wiki who is an admin (the `wiki-admin` gate by
    | default) and which roles a user has (a `wikiRoles()` method on your
    | user model, else spatie/laravel-permission's roles if installed).
    |
    */

    'spaces' => [
        'default' => 'general',
        'default_name' => 'General',
    ],

    'permissions' => [
        'resolver' => DefaultPermissionResolver::class,
    ],

    /*
    |--------------------------------------------------------------------------
    | Ask the wiki (AI search)
    |--------------------------------------------------------------------------
    |
    | Answers questions from the pages the asking user may view, citing them.
    | Off until `api_key` is set; `enabled` turns it off even then.
    |
    | `provider`: "anthropic" (Claude, the default), "openai" (any
    | OpenAI-compatible chat completions API: OpenAI, a local Ollama or vLLM
    | server...), or the class name of your own Ruvelo\Wiki\Ai\Contracts\
    | LanguageModel. `model` defaults to claude-opus-5-5 for Anthropic and
    | must be set for OpenAI-compatible servers. `base_url` overrides the
    | provider's address (for "openai", include the /v1).
    |
    | Retrieval uses the wiki's search to pick at most `max_pages` pages and
    | `max_chunks` passages from them, within `max_context_chars`. With
    | `embeddings.enabled`, passages are also found by meaning; run
    | `php artisan wiki:embed` once to index existing pages.
    |
    */

    'ai' => [
        'enabled' => (bool) env('WIKI_AI', true),
        'provider' => env('WIKI_AI_PROVIDER', 'anthropic'),
        'api_key' => env('WIKI_AI_KEY'),
        // Anthropic only: "api_key" (sent as x-api-key), or "oauth" if
        // api_key holds an OAuth access token (sent as a Bearer token).
        'token_type' => env('WIKI_AI_TOKEN_TYPE', 'api_key'),
        'model' => env('WIKI_AI_MODEL'),
        'base_url' => env('WIKI_AI_URL'),
        'max_tokens' => 16000,
        'timeout' => 120,

        // Anthropic only. Effort: low, medium, high, xhigh or max (null: the
        // model's default). Fallbacks: retry on Anthropic's default
        // substitute model if the requested one declines.
        'effort' => env('WIKI_AI_EFFORT', 'medium'),
        'fallbacks' => true,

        'max_pages' => 5,
        'max_chunks' => 8,
        'chunk_chars' => 1500,
        'max_context_chars' => 24000,

        // Who may ask: guests cost you API calls too.
        'allow_guests' => false,
        'middleware' => ['throttle:20,1'],

        'embeddings' => [
            'enabled' => (bool) env('WIKI_AI_EMBEDDINGS', false),
            // "openai" (OpenAI, Voyage, Ollama and other compatible
            // /embeddings APIs) or the class name of your own
            // Ruvelo\Wiki\Ai\Contracts\Embedder.
            'provider' => env('WIKI_AI_EMBEDDINGS_PROVIDER', 'openai'),
            'api_key' => env('WIKI_AI_EMBEDDINGS_KEY'),
            'model' => env('WIKI_AI_EMBEDDINGS_MODEL'),
            'base_url' => env('WIKI_AI_EMBEDDINGS_URL', 'https://api.openai.com/v1'),
            // Re-indexing a saved page calls the embeddings API. It runs
            // after the response is sent; true (or a queue name) sends it
            // to your queue instead.
            'queue' => env('WIKI_AI_EMBEDDINGS_QUEUE', false),
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Markdown
    |--------------------------------------------------------------------------
    |
    | Extra CommonMark extensions (class names or instances), and options
    | merged over the defaults. Raw HTML is escaped unless you change
    | `html_input`; only do that if every editor is trusted.
    |
    */

    'markdown' => [
        'extensions' => [
            // League\CommonMark\Extension\Footnote\FootnoteExtension::class,
        ],
        'options' => [],
    ],

    /*
    |--------------------------------------------------------------------------
    | Home page
    |--------------------------------------------------------------------------
    |
    | The slug shown at the wiki root.
    |
    */

    'home' => 'home',

    /*
    |--------------------------------------------------------------------------
    | Menu
    |--------------------------------------------------------------------------
    |
    | The left-hand menu is the page with this slug: headings become groups
    | and [[links]] become items. Without that page, the menu lists pages
    | alphabetically. Set to null to always use the automatic list.
    |
    */

    'sidebar' => 'sidebar',

    /*
    |--------------------------------------------------------------------------
    | Storage
    |--------------------------------------------------------------------------
    |
    | The wiki creates its tables with this prefix: pages, revisions, links,
    | spaces, grants and chunks. Set `run_migrations` to false if you publish the
    | migration and run it yourself.
    |
    */

    'table_prefix' => 'wiki_',

    'run_migrations' => true,

    /*
    |--------------------------------------------------------------------------
    | Authors
    |--------------------------------------------------------------------------
    |
    | The model revisions are attributed to, and the attribute used as the
    | author's display name. Defaults to your `users` auth provider's model.
    |
    */

    'user_model' => null,

    'user_name_attribute' => 'name',

    /*
    |--------------------------------------------------------------------------
    | Pagination
    |--------------------------------------------------------------------------
    */

    'per_page' => 50,

];
