<?php

namespace Nwidart\Modules\Language\Commands;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Nwidart\Modules\Language\Contracts\TranslationManagerInterface;

#[Signature('modules:language-database-to-file
    {--filters=* : Only these namespaces ("*" for the application lang folder)}
    {--locales=* : Only these locales}
    {--keep-existing : When a key exists on both sides, keep the file value}')]
#[Description('Export database translations into language files (on duplicate keys the database wins unless --keep-existing).')]
class LanguageDatabaseToFileCommand extends Command
{
    public function handle(TranslationManagerInterface $manager): int
    {
        $keepExisting = (bool) $this->option('keep-existing');

        $result = $manager->export(
            $this->listOption('filters'),
            $this->listOption('locales'),
            !$keepExisting,
        );

        foreach ($result->files as $file) {
            $this->components->twoColumnDetail($file, 'written');
        }

        foreach ($result->skipped as $reason) {
            $this->components->warn('Skipped ' . $reason);
        }

        $this->components->info(sprintf(
            '%d translation lines exported into %d files (%s).',
            $result->lines,
            count($result->files),
            $keepExisting ? 'existing file lines kept' : 'existing file lines overwritten',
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
