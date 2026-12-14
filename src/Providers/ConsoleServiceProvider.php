<?php

namespace Nwidart\Modules\Language\Providers;

use Illuminate\Support\ServiceProvider;
use Nwidart\Modules\Language\Commands;

class ConsoleServiceProvider extends ServiceProvider
{
    /**
     * The available commands
     * @var list<class-string>
     */
    protected array $commands = [
        Commands\LanguageFileToDatabaseCommand::class,
        Commands\LanguageDatabaseToFileCommand::class,
        Commands\ClearTranslationCacheCommand::class,
    ];

    public function register(): void
    {
        $this->commands(config('modules-language.commands', $this->commands));
    }

    /**
     * @return list<class-string>
     */
    public function provides(): array
    {
        return $this->commands;
    }
}
