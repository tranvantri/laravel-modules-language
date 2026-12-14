<?php

namespace Nwidart\Modules\Language\Observers;

use Nwidart\Modules\Language\Models\Translation;
use Nwidart\Modules\Language\Support\LanguageCache;

/**
 * Clears the cached group of a translation whenever it changes.
 */
class TranslationObserver
{
    public function __construct(protected LanguageCache $cache)
    {
    }

    public function saved(Translation $translation): void
    {
        $this->forget($translation);
    }

    public function deleted(Translation $translation): void
    {
        $this->forget($translation);
    }

    protected function forget(Translation $translation): void
    {
        $this->cache->forgetGroup($translation->locale, $translation->namespace, $translation->group);

        // Moved to another locale, namespace or group: the old group is stale too.
        if ($translation->wasChanged(['locale', 'namespace', 'group'])) {
            $this->cache->forgetGroup(
                (string) $translation->getOriginal('locale'),
                (string) $translation->getOriginal('namespace'),
                (string) $translation->getOriginal('group'),
            );
        }

        // The translator keeps loaded groups for the rest of the request.
        $this->cache->resetTranslator();
    }
}
