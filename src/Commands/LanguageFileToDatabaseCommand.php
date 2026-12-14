<?php

namespace Nwidart\Modules\Language\Commands;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Nwidart\Modules\Language\Contracts\TranslationManagerInterface;

#[Signature('modules:language-file-to-database
    {--filters=* : Only these namespaces ("*" for the application lang folder)}
    {--locales=* : Only these locales}
    {--keep-existing : When a key exists on both sides, keep the database value}')]
#[Description('Import language files into the database (on duplicate keys the file wins unless --keep-existing).')]
class LanguageFileToDatabaseCommand extends Command
{
    public function handle(TranslationManagerInterface $manager): int
    {
        $keepExisting = (bool) $this->option('keep-existing');

        $written = $manager->import(
            $this->listOption('filters'),
            $this->listOption('locales'),
            !$keepExisting,
        );

        $this->components->info(sprintf(
            '%d translation lines imported (%s).',
            $written,
            $keepExisting ? 'existing database lines kept' : 'existing database lines overwritten',
        ));

        return self::SUCCESS;
    }

    /**
     * @return list<string>
     */
    protected function listOption(string $name): array
    {
        return array_values(array_filter((array) $this->option($name), 'is_string'));
    }
}
