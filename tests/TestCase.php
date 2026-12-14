<?php

namespace Nwidart\Modules\Language\Tests;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Nwidart\Modules\Language\Contracts\TranslationManagerInterface;
use Nwidart\Modules\Language\LanguageServiceProvider;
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
        $app['config']->set('database.default', 'testing');
        $app['config']->set('database.connections.testing', [
            'driver' => 'sqlite',
            'database' => ':memory:',
            'prefix' => '',
        ]);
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
