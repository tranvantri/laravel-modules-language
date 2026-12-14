<?php

namespace Nwidart\Modules\Language\Contracts;

use Illuminate\Support\Collection;
use Nwidart\Modules\Language\Models\Language;

interface LanguageRepositoryInterface
{
    /**
     * Every language, from cache.
     *
     * @return Collection<int, Language>
     */
    public function all(): Collection;

    /**
     * language_code => name, for select boxes.
     *
     * @param bool|null $active null for all, true for active only, false for inactive only.
     * @return array<string, string>
     */
    public function getOptions(?bool $active = null): array;

    /**
     * @return Collection<int, Language>
     */
    public function getActiveLanguages(): Collection;

    public function getDefaultLanguage(): ?Language;

    public function findByCode(string $code): ?Language;
}
