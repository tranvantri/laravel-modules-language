<?php

namespace Nwidart\Modules\Language\Concerns;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use Nwidart\Modules\Language\Attributes\TranslatedSlug;
use Nwidart\Modules\Language\Models\ModelTranslation;
use ReflectionClass;

/**
 * Fills the slugs declared with #[TranslatedSlug(...)] when the model is
 * saved: an empty slug is made from the source field, and every slug is made
 * unique per model type and locale ("title", "title-2", ...).
 *
 * Use together with HasTranslations; both fields must be translatable.
 *
 * @mixin Model
 */
trait HasTranslatedSlugs
{
    public static function bootHasTranslatedSlugs(): void
    {
        static::saving(function (Model $model): void {
            /** @var Model&self $model */
            $model->fillTranslatedSlugs();
        });
    }

    /**
     * @return list<TranslatedSlug>
     */
    public static function translatedSlugs(): array
    {
        return array_map(
            fn ($attribute) => $attribute->newInstance(),
            (new ReflectionClass(static::class))->getAttributes(TranslatedSlug::class),
        );
    }

    protected function fillTranslatedSlugs(): void
    {
        foreach (static::translatedSlugs() as $slug) {
            foreach (array_keys($this->pendingTranslations) as $locale) {
                $this->fillTranslatedSlug($slug, $locale);
            }
        }
    }

    protected function fillTranslatedSlug(TranslatedSlug $slug, string $locale): void
    {
        $pending = $this->pendingTranslations[$locale];
        $source = $this->translate($slug->from, $locale, false);
        $current = $this->translate($slug->field, $locale, false);

        if ($source === null) {
            return;
        }

        $slugTouched = array_key_exists($slug->field, $pending);

        if (!$slugTouched && $current !== null) {
            return;
        }

        $base = $this->slugify($slugTouched && $current !== null ? $current : $source, $locale, $slug->maxLength);

        $this->pendingTranslations[$locale][$slug->field] = $this->uniqueSlug($slug->field, $locale, $base);
    }

    /**
     * Latin text becomes ASCII ("Xin chào" -> "xin-chao"); other scripts keep
     * their letters ("こんにちは 世界" -> "こんにちは-世界"), since transliterating
     * them gives readings of another language.
     */
    protected function slugify(string $value, string $locale, int $maxLength): string
    {
        $latin = preg_match('/[^\p{Latin}\p{N}\p{P}\p{Z}\p{S}\p{M}]/u', $value) === 0;
        $slug = $latin ? Str::slug($value, '-', $locale) : '';

        if ($slug === '') {
            $slug = trim((string) preg_replace('/[^\p{L}\p{N}\p{M}]+/u', '-', mb_strtolower($value)), '-');
        }

        if ($slug === '') {
            $slug = 'item';
        }

        return rtrim(mb_substr($slug, 0, $maxLength), '-');
    }

    protected function uniqueSlug(string $field, string $locale, string $base): string
    {
        $taken = ModelTranslation::query()
            ->where('translatable_type', $this->getMorphClass())
            ->where('locale', $locale)
            ->where('field', $field)
            ->where(fn ($query) => $query->where('value', $base)->orWhere('value', 'like', $base . '-%'))
            ->when($this->exists, fn ($query) => $query->where('translatable_id', '!=', (string) $this->getKey()))
            ->pluck('value')
            ->all();

        if (!in_array($base, $taken, true)) {
            return $base;
        }

        $suffix = 2;

        while (in_array($base . '-' . $suffix, $taken, true)) {
            $suffix++;
        }

        return $base . '-' . $suffix;
    }
}
