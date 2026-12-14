<?php

namespace Nwidart\Modules\Language\Support;

use Nwidart\Modules\Language\Contracts\LanguageRepositoryInterface;
use Nwidart\Modules\Language\Models\Language;

/**
 * Validation rules for a form that posts translated fields as
 * translations[{locale}][{field}].
 *
 * The rules are written for the default language. In other languages the whole
 * locale is optional: a "required" field becomes required only when another
 * field of the same locale is filled.
 */
final class TranslationRules
{
    /**
     * @param array<string, string|array<int, mixed>> $rules field => rules for the default language
     * @param list<string>|null $locales Allowed locales; null means the active languages.
     * @param string|null $defaultLocale null means the default language.
     * @return array<string, mixed>
     */
    public static function make(
        array $rules,
        ?array $locales = null,
        ?string $defaultLocale = null,
        string $attribute = 'translations',
    ): array {
        [$locales, $defaultLocale] = self::resolveLocales($locales, $defaultLocale);
        $fields = array_keys($rules);

        $result = [
            $attribute => ['required', 'array:' . implode(',', $locales), 'required_array_keys:' . $defaultLocale],
        ];

        foreach ($locales as $locale) {
            $result[$attribute . '.' . $locale] = ['array:' . implode(',', $fields)];

            foreach ($rules as $field => $fieldRules) {
                $fieldRules = is_string($fieldRules) ? explode('|', $fieldRules) : $fieldRules;

                if ($locale !== $defaultLocale) {
                    $fieldRules = self::optional($fieldRules, $field, $fields, $attribute . '.' . $locale);
                }

                $result[$attribute . '.' . $locale . '.' . $field] = $fieldRules;
            }
        }

        return $result;
    }

    /**
     * Readable names for error messages: translations.vi.title => "title (vi)".
     *
     * @param list<string> $fields
     * @param array<string, string> $labels field => label
     * @param list<string>|null $locales
     * @return array<string, string>
     */
    public static function attributes(array $fields, array $labels = [], ?array $locales = null, string $attribute = 'translations'): array
    {
        [$locales] = self::resolveLocales($locales, null);
        $result = [];

        foreach ($locales as $locale) {
            foreach ($fields as $field) {
                $result[$attribute . '.' . $locale . '.' . $field] = ($labels[$field] ?? $field) . ' (' . $locale . ')';
            }
        }

        return $result;
    }

    /**
     * @param array<int, mixed> $rules
     * @param list<string> $fields
     * @return array<int, mixed>
     */
    private static function optional(array $rules, string $field, array $fields, string $prefix): array
    {
        $others = array_map(
            fn (string $other) => $prefix . '.' . $other,
            array_values(array_filter($fields, fn (string $other) => $other !== $field)),
        );
        $optional = ['nullable'];

        foreach ($rules as $rule) {
            if ($rule === 'required') {
                if ($others !== []) {
                    $optional[] = 'required_with:' . implode(',', $others);
                }

                continue;
            }

            if ($rule !== 'nullable') {
                $optional[] = $rule;
            }
        }

        return $optional;
    }

    /**
     * @param list<string>|null $locales
     * @return array{0: list<string>, 1: string}
     */
    private static function resolveLocales(?array $locales, ?string $defaultLocale): array
    {
        $repository = app(LanguageRepositoryInterface::class);

        $locales ??= $repository->getActiveLanguages()
            ->map(fn (Language $language) => $language->language_code)
            ->values()
            ->all();
        $defaultLocale ??= $repository->getDefaultLanguage()->language_code ?? (string) config('app.fallback_locale');

        if (!in_array($defaultLocale, $locales, true)) {
            $locales[] = $defaultLocale;
        }

        return [array_values($locales), $defaultLocale];
    }
}
