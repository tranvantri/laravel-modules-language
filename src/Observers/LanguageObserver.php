<?php

namespace Nwidart\Modules\Language\Observers;

use Nwidart\Modules\Language\Models\Language;
use Nwidart\Modules\Language\Support\LanguageCache;

class LanguageObserver
{
    public function __construct(protected LanguageCache $cache)
    {
    }

    public function saved(Language $language): void
    {
        // Only one default language per store.
        if ($language->is_default && ($language->wasRecentlyCreated || $language->wasChanged('is_default'))) {
            Language::query()
                ->whereKeyNot($language->getKey())
                ->where('store_id', $language->store_id)
                ->where('is_default', true)
                ->update(['is_default' => false]);
        }

        $this->cache->forgetLanguages();
    }

    public function deleted(Language $language): void
    {
        $this->cache->forgetLanguages();
    }
}
