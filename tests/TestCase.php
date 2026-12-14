<?php

namespace Nwidart\Modules\Language\Tests;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Nwidart\Modules\Language\Contracts\TranslationManagerInterface;
use Nwidart\Modules\Language\LanguageServiceProvider;
use Nwidart\Modules\Language\Models\Language;
use Orchestra\Testbench\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    use RefreshDatabase;

    /**
     * @param \Illuminate\Foundation\Application $app
     * @return array<int, class-string>
     */
    protected function getPackageProviders($app): array
    {
        return [
            LanguageServiceProvider::class,
        ];
    }

    /**
     * @param \Illuminate\Foundation\Application $app
     */
    protected function defineEnvironment($app): void
    {
        $app->useLangPath($this->fixturesPath() . '/lang');

        $app['config']->set('app.locale', 'en');
        $app['config']->set('app.fallback_locale', 'en');
        $app['config']->set('cache.default', 'array');
        // Like a real Laravel 13 store: values are serialized and objects are refused.
        $app['config']->set('cache.stores.array.serialize', true);
        $app['config']->set('cache.serializable_classes', false);
        $app['config']->set('database.default', 'testing');
        $app['config']->set('database.connections.testing', $this->testConnection());
    }

    /**
     * sqlite in memory; TEST_DB_CONNECTION=mysql runs the suite against MySQL.
     *
     * @return array<string, mixed>
     */
    protected function testConnection(): array
    {
        if (env('TEST_DB_CONNECTION') === 'mysql') {
            return [
                'driver' => 'mysql',
                'host' => env('TEST_DB_HOST', '127.0.0.1'),
                'port' => env('TEST_DB_PORT', '3306'),
                'database' => env('TEST_DB_DATABASE', 'modules_language_test'),
                'username' => env('TEST_DB_USERNAME', 'root'),
                'password' => env('TEST_DB_PASSWORD', ''),
                'charset' => 'utf8mb4',
                'collation' => 'utf8mb4_unicode_ci',
                'prefix' => '',
            ];
        }

        return [
            'driver' => 'sqlite',
            'database' => ':memory:',
            'prefix' => '',
        ];
    }

    protected function defineDatabaseMigrations(): void
    {
        $this->loadMigrationsFrom(__DIR__ . '/database/migrations');
    }

    /**
     * en (default), vi and ja active, fr inactive.
     */
    protected function seedLanguages(): void
    {
        Language::factory()->default()->create(['language_code' => 'en', 'name' => 'English']);
        Language::factory()->create(['language_code' => 'vi', 'name' => 'Tiếng Việt']);
        Language::factory()->create(['language_code' => 'ja', 'name' => '日本語']);
        Language::factory()->inactive()->create(['language_code' => 'fr', 'name' => 'Français']);
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->registerBlogModule();
    }

    /**
     * Folder with lang/ and modules/ fixtures. Tests that write files use a copy.
     */
    protected function fixturesPath(): string
    {
        return __DIR__ . '/fixtures';
    }

    /**
     * Like a module service provider calling loadTranslationsFrom(..., 'blog').
     */
    protected function registerBlogModule(): void
    {
        $this->app['translator']->addNamespace('blog', $this->fixturesPath() . '/modules/blog/lang');
    }

    /**
     * Simulate the next HTTP request: a fresh translator, same cache and database.
     */
    protected function nextRequest(): void
    {
        $this->app->forgetInstance('translator');
        $this->app->setLocale('en');
        $this->registerBlogModule();
    }

    protected function manager(): TranslationManagerInterface
    {
        return $this->app->make(TranslationManagerInterface::class);
    }

    /**
     * @param callable(): mixed $callback
     */
    protected function countQueries(callable $callback): int
    {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $callback();
        $count = count(DB::getQueryLog());
        DB::disableQueryLog();

        return $count;
    }
}
