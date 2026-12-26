<?php

declare(strict_types=1);

namespace Ruvelo\Wiki\Tests;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Orchestra\Testbench\TestCase as Orchestra;
use Ruvelo\Wiki\Tests\Fixtures\User;
use Ruvelo\Wiki\WikiServiceProvider;

abstract class TestCase extends Orchestra
{
    use RefreshDatabase;

    protected function getPackageProviders($app): array
    {
        return [WikiServiceProvider::class];
    }

    protected function defineEnvironment($app): void
    {
        $app['config']->set('app.key', 'base64:'.base64_encode(str_repeat('l', 32)));
        $app['config']->set('database.default', 'testing');
        $app['config']->set('database.connections.testing', self::database());
        $app['config']->set('auth.providers.users.model', User::class);
    }

    /**
     * SQLite in memory, or the MySQL, MariaDB or PostgreSQL that
     * DB_CONNECTION names (CI runs the suite on each).
     *
     * @return array<string, mixed>
     */
    private static function database(): array
    {
        $driver = getenv('DB_CONNECTION') ?: 'sqlite';
        $driver = $driver === 'testing' ? 'sqlite' : $driver;

        if ($driver === 'sqlite') {
            return ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '', 'foreign_key_constraints' => true];
        }

        return [
            'driver' => $driver,
            'host' => getenv('DB_HOST') ?: '127.0.0.1',
            'port' => getenv('DB_PORT') ?: ($driver === 'pgsql' ? '5432' : '3306'),
            'database' => getenv('DB_DATABASE') ?: 'wiki_test',
            'username' => getenv('DB_USERNAME') ?: 'root',
            'password' => getenv('DB_PASSWORD') ?: '',
            'charset' => $driver === 'pgsql' ? 'utf8' : 'utf8mb4',
            'collation' => $driver === 'pgsql' ? null : 'utf8mb4_unicode_ci',
            'prefix' => '',
            'strict' => true,
        ];
    }

    /**
     * The app's users table is a fixture migration, so RefreshDatabase
     * builds it with the wiki's.
     */
    protected function defineDatabaseMigrations(): void
    {
        $this->app->afterResolving('migrator', fn ($migrator) => $migrator->path(__DIR__.'/Fixtures/migrations'));
    }

    protected function user(string $name = 'Ada'): User
    {
        return User::forceCreate([
            'name' => $name,
            'email' => strtolower($name).'@example.com',
            'password' => 'secret',
        ]);
    }
}
