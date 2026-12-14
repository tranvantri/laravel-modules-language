<?php

namespace Nwidart\Modules\Language;

use Illuminate\Contracts\Foundation\Application;
use Illuminate\Contracts\Translation\Loader;
use Illuminate\Foundation\Http\Events\RequestHandled;
use Illuminate\Queue\Events\JobProcessing;
use Illuminate\Support\ServiceProvider;
use Nwidart\Modules\Language\Contracts\LanguageRepositoryInterface;
use Nwidart\Modules\Language\Contracts\TranslationManagerInterface;
use Nwidart\Modules\Language\Providers\BootstrapServiceProvider;
use Nwidart\Modules\Language\Providers\ConsoleServiceProvider;
use Nwidart\Modules\Language\Repositories\LanguageRepository;
use Nwidart\Modules\Language\Services\DatabaseTranslationLoader;
use Nwidart\Modules\Language\Services\TranslationManager;
use Nwidart\Modules\Language\Support\LanguageCache;

class LanguageServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__ . '/../config/config.php', 'modules-language');

        $this->app->singleton(LanguageCache::class);

        // Keep Laravel's own translator and file loader; only wrap the loader so
        // database lines override file lines.
        $this->app->extend('translation.loader', function (Loader $loader, Application $app) {
            if ($loader instanceof DatabaseTranslationLoader) {
                return $loader;
            }

            return new DatabaseTranslationLoader($loader, $app->make(LanguageCache::class));
        });

        $this->app->singleton(TranslationManagerInterface::class, function (Application $app) {
            return new TranslationManager(
                $app->make('translation.loader'),
                $app->make(LanguageCache::class),
                $app->make('files'),
                $app->make('config'),
            );
        });
        $this->app->alias(TranslationManagerInterface::class, TranslationManager::class);

        $this->app->singleton(LanguageRepositoryInterface::class, LanguageRepository::class);

        $this->app->register(ConsoleServiceProvider::class);
    }

    public function boot(): void
    {
        $this->publishes([
            __DIR__ . '/../config/config.php' => config_path('modules-language.php'),
        ], 'config');

        $this->app->register(BootstrapServiceProvider::class);

        // Long-running workers (queue, Octane) must see language changes made by other processes.
        $this->app['events']->listen(
            [RequestHandled::class, JobProcessing::class],
            fn () => $this->app->make(LanguageCache::class)->forgetLoadedLanguages(),
        );
    }
}
