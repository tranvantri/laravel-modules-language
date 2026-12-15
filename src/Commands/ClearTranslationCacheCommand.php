<?php

namespace Nwidart\Modules\Language\Commands;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Nwidart\Modules\Language\Contracts\TranslationManagerInterface;

#[Signature('modules:language-cache-clear')]
#[Description('Clear cached database translations and languages (the rest of the cache is untouched).')]
class ClearTranslationCacheCommand extends Command
{
    public function handle(TranslationManagerInterface $manager): int
    {
        $manager->flushCache();

        $this->components->info('Translation cache cleared.');

        return self::SUCCESS;
    }
}
