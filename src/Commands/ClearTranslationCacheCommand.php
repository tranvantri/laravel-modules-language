<?php

namespace Nwidart\Modules\Language\Commands;

use Illuminate\Console\Command;
use Nwidart\Modules\Language\Contracts\TranslationManagerInterface;

class ClearTranslationCacheCommand extends Command
{
    /**
     * @var string
     */
    protected $signature = 'modules:language-cache-clear';

    /**
     * @var string
     */
    protected $description = 'Clear cached database translations and languages (the rest of the cache is untouched).';

    public function handle(TranslationManagerInterface $manager): int
    {
        $manager->flushCache();

        $this->components->info('Translation cache cleared.');

        return self::SUCCESS;
    }
}
