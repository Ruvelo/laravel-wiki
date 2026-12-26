<?php

declare(strict_types=1);

namespace Ruvelo\Wiki;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;
use Laravel\Mcp\Server\Registrar;
use Ruvelo\Wiki\Access\Access;
use Ruvelo\Wiki\Access\DefaultPermissionResolver;
use Ruvelo\Wiki\Access\PermissionResolver;
use Ruvelo\Wiki\Ai\Chunker;
use Ruvelo\Wiki\Ai\Clients\AnthropicClient;
use Ruvelo\Wiki\Ai\Clients\OpenAiCompatibleClient;
use Ruvelo\Wiki\Ai\Contracts\Embedder;
use Ruvelo\Wiki\Ai\Contracts\LanguageModel;
use Ruvelo\Wiki\Ai\EmbeddingIndex;
use Ruvelo\Wiki\Ai\Embeddings\OpenAiCompatibleEmbedder;
use Ruvelo\Wiki\Ai\IndexPageEmbeddings;
use Ruvelo\Wiki\Console\EmbedCommand;
use Ruvelo\Wiki\Console\ExportCommand;
use Ruvelo\Wiki\Console\GrantCommand;
use Ruvelo\Wiki\Console\ImportCommand;
use Ruvelo\Wiki\Console\MoveCommand;
use Ruvelo\Wiki\Console\SpaceCommand;
use Ruvelo\Wiki\Events\PageSaved;
use Ruvelo\Wiki\Markdown\Renderer;
use Ruvelo\Wiki\Mcp\LocalWikiServer;
use Ruvelo\Wiki\Models\Page;
use Ruvelo\Wiki\Models\Space;
use Ruvelo\Wiki\Support\Navigation;

class WikiServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/wiki.php', 'wiki');

        $this->app->singleton(Renderer::class);

        $this->app->bindIf(PermissionResolver::class, function ($app): PermissionResolver {
            $class = config('wiki.permissions.resolver') ?: DefaultPermissionResolver::class;

            return $app->make($class);
        });

        // Caches roles per request (or job), never across them.
        $this->app->scoped(Access::class);

        $this->app->bindIf(LanguageModel::class, function ($app): LanguageModel {
            $provider = config('wiki.ai.provider', 'anthropic');

            return match ($provider) {
                'anthropic', null, '' => AnthropicClient::fromConfig(),
                'openai' => OpenAiCompatibleClient::fromConfig(),
                default => $app->make($provider),
            };
        });

        $this->app->bindIf(Embedder::class, function ($app): Embedder {
            $provider = config('wiki.ai.embeddings.provider', 'openai');

            return $provider === 'openai' || $provider === null || $provider === ''
                ? OpenAiCompatibleEmbedder::fromConfig()
                : $app->make($provider);
        });

        $this->app->bind(EmbeddingIndex::class, fn ($app) => new EmbeddingIndex(
            $app->make(Embedder::class),
            new Chunker((int) config('wiki.ai.chunk_chars', 1500)),
        ));
    }

    public function boot(): void
    {
        $this->loadViewsFrom(__DIR__.'/../resources/views', 'wiki');
        $this->loadTranslationsFrom(__DIR__.'/../lang', 'wiki');

        View::composer('wiki::*', function ($view): void {
            $view->with('canEdit', app(Access::class)->mayEditSomething(auth()->user()));
            $view->with('canAsk', Wiki::aiEnabled() && (auth()->check() || config('wiki.ai.allow_guests', false)));
        });

        View::composer('wiki::layout', function ($view): void {
            $view->with('spaceMenu', fn () => Space::query()->visibleTo(auth()->user())->orderBy('name')->get(['id', 'name', 'slug', 'visibility']));
        });

        $this->defineGates();

        // Keep passages and their embeddings in step with the pages: on the
        // queue when `ai.embeddings.queue` says so, else after the response
        // is sent (in the console, straight away).
        Event::listen(PageSaved::class, function (PageSaved $event): void {
            if (! Wiki::aiEnabled() || ! config('wiki.ai.embeddings.enabled', false)) {
                return;
            }

            $job = new IndexPageEmbeddings((int) $event->page->getKey());
            $queue = config('wiki.ai.embeddings.queue', false);

            if ($queue !== false && $queue !== null && $queue !== '') {
                dispatch($job->onQueue(is_string($queue) ? $queue : null));
            } elseif ($this->app->runningInConsole()) {
                $job->handle(app(EmbeddingIndex::class));
            } else {
                dispatch($job)->afterResponse();
            }
        });

        // The menu renders only if the layout shows it (not in the editor).
        View::composer('wiki::layout', function ($view): void {
            $data = $view->getData();
            $current = ($data['page'] ?? null) instanceof Page ? $data['page']->slug : ($data['slug'] ?? null);

            $view->with('sidebar', fn (): string => Navigation::sidebar(is_string($current) ? $current : null));
        });

        if (config('wiki.routes', true)) {
            $this->loadRoutesFrom(__DIR__.'/../routes/web.php');
        }

        if (config('wiki.api.enabled', false)) {
            $this->loadRoutesFrom(__DIR__.'/../routes/api.php');
        }

        if (config('wiki.mcp.enabled', false)) {
            $this->registerMcpServer();
        }

        if (config('wiki.run_migrations', true)) {
            $this->loadMigrationsFrom(__DIR__.'/../database/migrations');
        }

        if ($this->app->runningInConsole()) {
            $this->commands([
                ImportCommand::class,
                ExportCommand::class,
                SpaceCommand::class,
                GrantCommand::class,
                MoveCommand::class,
                EmbedCommand::class,
            ]);

            $this->publishes([
                __DIR__.'/../config/wiki.php' => config_path('wiki.php'),
            ], 'wiki-config');

            $this->publishes([
                __DIR__.'/../resources/views' => resource_path('views/vendor/wiki'),
            ], 'wiki-views');

            $this->publishes([
                __DIR__.'/../lang' => $this->app->langPath('vendor/wiki'),
            ], 'wiki-lang');

            $this->publishesMigrations([
                __DIR__.'/../database/migrations' => database_path('migrations'),
            ], 'wiki-migrations');
        }
    }

    /**
     * `wiki.view`, `wiki.edit` and `wiki.admin`, for a page or a space, so
     * apps can use @can, $user->can() and policies with the wiki's rules.
     * An app that defines them first keeps its own.
     */
    private function defineGates(): void
    {
        foreach (['view', 'edit', 'admin'] as $ability) {
            if (! Gate::has("wiki.{$ability}")) {
                Gate::define("wiki.{$ability}", fn (?Authenticatable $user, Page|Space $subject): bool => app(Access::class)->can($user, $ability, $subject));
            }
        }
    }

    /**
     * The MCP server is optional: it needs laravel/mcp, which the wiki only
     * suggests. Without it, say so in the log rather than break the app.
     */
    private function registerMcpServer(): void
    {
        if (! class_exists(Registrar::class)) {
            logger()->warning('The wiki MCP server is enabled (wiki.mcp.enabled), but laravel/mcp is not installed. Run: composer require laravel/mcp');

            return;
        }

        $handle = config('wiki.mcp.local');
        if (is_string($handle) && $handle !== '') {
            $this->app->make(Registrar::class)->local($handle, LocalWikiServer::class);
        }

        if (filled(config('wiki.mcp.path'))) {
            $this->loadRoutesFrom(__DIR__.'/../routes/mcp.php');
        }
    }
}
