<?php

namespace Nwidart\Modules\Language\Commands;

use Illuminate\Console\Command;
use Nwidart\Modules\Language\Contracts\TranslationManagerInterface;

class LanguageFileToDatabaseCommand extends Command
{
    /**
     * @var string
     */
    protected $signature = 'modules:language-file-to-database
        {--filters=* : Only these namespaces ("*" for the application lang folder)}
        {--force : Overwrite lines that already exist in the database}';

    /**
     * @var string
     */
    protected $description = 'Copy language files into the database (existing lines are kept unless --force).';

    public function handle(TranslationManagerInterface $manager): int
    {
        /** @var string[] $filters */
        $filters = array_values(array_filter((array) $this->option('filters'), 'is_string'));
        $force = (bool) $this->option('force');

        $written = $manager->import($filters, $force);

        $this->components->info(sprintf(
            '%d translation lines %s.',
            $written,
            $force ? 'written (existing lines overwritten)' : 'added (existing lines kept)',
        ));

        return self::SUCCESS;
    }
}
