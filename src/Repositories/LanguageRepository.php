<?php

namespace Nwidart\Modules\Language\Repositories;

use Illuminate\Support\Collection;
use Nwidart\Modules\Language\Contracts\LanguageRepositoryInterface;
use Nwidart\Modules\Language\Models\Language;
use Nwidart\Modules\Language\Support\LanguageCache;

class LanguageRepository implements LanguageRepositoryInterface
{
    public function __construct(protected LanguageCache $cache)
    {
    }

    public function all(): Collection
    {
        /** @var Collection<int, Language> $languages */
        $languages = $this->cache->rememberLanguages(
            fn () => Language::query()->orderBy('name')->get(),
        );

        return $languages;
    }

    public function getOptions(?bool $active = null): array
    {
        return $this->all()
            ->when($active !== null, fn (Collection $languages) => $languages->where('is_active', $active))
            ->mapWithKeys(fn (Language $language) => [$language->language_code => $language->name])
            ->all();
    }

    public function getActiveLanguages(): Collection
    {
        return $this->all()->where('is_active', true)->values();
    }

    public function getDefaultLanguage(): ?Language
    {
        return $this->all()->firstWhere('is_default', true);
    }

    public function findByCode(string $code): ?Language
    {
        return $this->all()->firstWhere('language_code', $code);
    }
}
