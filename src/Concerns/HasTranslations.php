<?php

namespace Nwidart\Modules\Language\Concerns;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\QueryException;
use InvalidArgumentException;
use Nwidart\Modules\Language\Attributes\Translatable;
use Nwidart\Modules\Language\Contracts\LanguageRepositoryInterface;
use Nwidart\Modules\Language\Models\Language;
use Nwidart\Modules\Language\Models\ModelTranslation;
use Nwidart\Modules\Language\Relations\TranslationsRelation;
use Nwidart\Modules\Language\Support\TranslationPath;
use ReflectionClass;

/**
 * Stores the fields declared with #[Translatable([...])] per locale in the
 * shared model translations table.
 *
 * Changes made with setTranslation(), fillTranslations() or forgetLocale() are
 * written when the model is saved, like any other attribute. Translated fields
 * must not be columns of the model's own table.
 *
 * @mixin Model
 */
trait HasTranslations
{
    /**
     * Unsaved changes: locale => field => value (null deletes the field).
     *
     * @var array<string, array<string, string|null>>
     */
    protected array $pendingTranslations = [];

    /**
     * @var array<class-string, list<string>>
     */
    protected static array $translatableFieldCache = [];

    public static function bootHasTranslations(): void
    {
        static::saving(function (Model $model): void {
            /** @var Model&self $model */
            if ($model->exists && $model->pendingTranslations !== [] && $model->usesTimestamps()) {
                $model->updateTimestamps();
            }
        });

        static::saved(function (Model $model): void {
            /** @var Model&self $model */
            $model->persistPendingTranslations();
        });

        static::deleted(function (Model $model): void {
            /** @var Model&self $model */
            if (method_exists($model, 'isForceDeleting') && !$model->isForceDeleting()) {
                return;
            }

            $model->translations()->delete();
        });
    }

    /**
     * @return list<string>
     */
    public static function translatableFields(): array
    {
        if (isset(static::$translatableFieldCache[static::class])) {
            return static::$translatableFieldCache[static::class];
        }

        $attributes = (new ReflectionClass(static::class))->getAttributes(Translatable::class);

        if ($attributes === []) {
            throw new InvalidArgumentException(static::class . ' uses HasTranslations but has no #[Translatable([...])] attribute.');
        }

        return static::$translatableFieldCache[static::class] = array_values($attributes[0]->newInstance()->fields);
    }

    public static function isTranslatableField(string $field): bool
    {
        return in_array($field, static::translatableFields(), true);
    }

    /**
     * @return TranslationsRelation<$this>
     */
    public function translations(): TranslationsRelation
    {
        $instance = $this->newRelatedInstance(ModelTranslation::class);
        $table = $instance->getTable();

        return new TranslationsRelation(
            $instance->newQuery(),
            $this,
            $table . '.translatable_type',
            $table . '.translatable_id',
            $this->getKeyName(),
        );
    }

    /**
     * The value of a field in $locale (the current locale by default).
     *
     * With $fallback, a missing value is taken from the default language and
     * then from app.fallback_locale.
     */
    public function translate(string $field, ?string $locale = null, bool $fallback = true): ?string
    {
        $this->assertTranslatableField($field);

        $locale ??= app()->getLocale();
        $locales = $fallback ? array_values(array_unique([$locale, ...static::fallbackLocales()])) : [$locale];

        foreach ($locales as $candidate) {
            $value = $this->storedTranslation($field, $candidate);

            if ($value !== null && $value !== '') {
                return $value;
            }
        }

        return null;
    }

    /**
     * The locale translate() would take $field from, or null when there is no value.
     */
    public function translatedLocaleFor(string $field, ?string $locale = null): ?string
    {
        $this->assertTranslatableField($field);

        $locale ??= app()->getLocale();

        foreach (array_values(array_unique([$locale, ...static::fallbackLocales()])) as $candidate) {
            $value = $this->storedTranslation($field, $candidate);

            if ($value !== null && $value !== '') {
                return $candidate;
            }
        }

        return null;
    }

    /**
     * The locale to show the whole model in, so fields are not mixed across
     * languages: $locale (the current locale by default) when it has any
     * field, else the first fallback that has one.
     */
    public function displayLocale(?string $locale = null): ?string
    {
        $locale ??= app()->getLocale();
        $translated = $this->translatedLocales();

        foreach (array_values(array_unique([$locale, ...static::fallbackLocales()])) as $candidate) {
            if (in_array($candidate, $translated, true)) {
                return $candidate;
            }
        }

        return null;
    }

    /**
     * Set one field in one locale; an empty value deletes it on save.
     */
    public function setTranslation(string $field, string $locale, ?string $value): static
    {
        $this->assertTranslatableField($field);
        $this->assertLocale($locale);

        $this->pendingTranslations[$locale][$field] = $value === null || $value === '' ? null : $value;

        return $this;
    }

    /**
     * Set several fields of one locale: ['title' => '...', 'body' => '...'].
     *
     * @param array<string, string|null> $values
     */
    public function setTranslations(string $locale, array $values): static
    {
        foreach ($values as $field => $value) {
            $this->setTranslation($field, $locale, $value);
        }

        return $this;
    }

    /**
     * Set every given locale: ['en' => ['title' => '...'], 'vi' => [...]].
     *
     * @param array<string, array<string, string|null>> $translations
     */
    public function fillTranslations(array $translations): static
    {
        foreach ($translations as $locale => $values) {
            $this->setTranslations((string) $locale, $values);
        }

        return $this;
    }

    /**
     * Delete every field of $locale on save.
     */
    public function forgetLocale(string $locale): static
    {
        $this->assertLocale($locale);

        foreach (static::translatableFields() as $field) {
            $this->pendingTranslations[$locale][$field] = null;
        }

        return $this;
    }

    /**
     * Saved values plus unsaved changes.
     *
     * @return ($locale is null ? array<string, array<string, string>> : array<string, string>)
     */
    public function getTranslations(?string $locale = null): array
    {
        $values = $this->storedTranslations();

        foreach ($this->pendingTranslations as $pendingLocale => $fields) {
            foreach ($fields as $field => $value) {
                if ($value === null) {
                    unset($values[$pendingLocale][$field]);
                } else {
                    $values[$pendingLocale][$field] = $value;
                }
            }

            if (($values[$pendingLocale] ?? []) === []) {
                unset($values[$pendingLocale]);
            }
        }

        $order = array_flip(static::translatableFields());

        foreach ($values as &$fields) {
            uksort($fields, fn (string $a, string $b) => ($order[$a] ?? PHP_INT_MAX) <=> ($order[$b] ?? PHP_INT_MAX));
        }
        unset($fields);

        if ($locale !== null) {
            return $values[$locale] ?? [];
        }

        ksort($values);

        return $values;
    }

    /**
     * Locales that have at least one field.
     *
     * @return list<string>
     */
    public function translatedLocales(): array
    {
        return array_keys($this->getTranslations());
    }

    /**
     * Active languages that have no field yet, in the language list order.
     *
     * @return list<string>
     */
    public function missingLocales(): array
    {
        $translated = $this->translatedLocales();

        return array_values(array_filter(
            static::activeLocales(),
            fn (string $locale) => !in_array($locale, $translated, true),
        ));
    }

    public function hasUnsavedTranslations(): bool
    {
        return $this->pendingTranslations !== [];
    }

    /**
     * Translated fields read like attributes, in the current locale.
     *
     * @param string $key
     */
    public function getAttribute($key): mixed
    {
        if (!array_key_exists($key, $this->attributes) && static::isTranslatableField($key)) {
            return $this->translate($key);
        }

        return parent::getAttribute($key);
    }

    /**
     * Writing a translated field sets it in the current locale.
     *
     * @param string $key
     */
    public function setAttribute($key, $value): mixed
    {
        if (static::isTranslatableField($key)) {
            return $this->setTranslation($key, app()->getLocale(), $value === null ? null : (string) $value);
        }

        return parent::setAttribute($key, $value);
    }

    /**
     * @return array<string, mixed>
     */
    public function attributesToArray(): array
    {
        $attributes = parent::attributesToArray();

        foreach (static::translatableFields() as $field) {
            $attributes[$field] = $this->translate($field);
        }

        return $attributes;
    }

    /**
     * Models with $field equal to $value in $locale (any locale when null).
     *
     * @param Builder<static> $query
     * @return Builder<static>
     */
    public function scopeWhereTranslation(Builder $query, string $field, string $value, ?string $locale = null): Builder
    {
        $this->assertTranslatableField($field);

        $query->whereIn(
            $this->getQualifiedKeyName(),
            $this->translationQuery($field)
                ->select('translatable_id')
                ->where('value', $value)
                ->when($locale !== null, fn ($q) => $q->where('locale', $locale)),
        );

        return $query;
    }

    /**
     * Eager load only the locales that will be shown: the current locale and
     * the fallbacks by default. translate() for other locales then returns null.
     *
     * @param Builder<static> $query
     * @param list<string>|null $locales
     * @return Builder<static>
     */
    public function scopeWithTranslations(Builder $query, ?array $locales = null): Builder
    {
        $locales ??= array_values(array_unique([app()->getLocale(), ...static::fallbackLocales()]));

        return $query->with(['translations' => fn ($relation) => $relation->whereIn('locale', $locales)]);
    }

    /**
     * Order by a field in $locale, taking the default language where it is missing.
     *
     * @param Builder<static> $query
     * @return Builder<static>
     */
    public function scopeOrderByTranslation(Builder $query, string $field, ?string $locale = null, string $direction = 'asc'): Builder
    {
        $this->assertTranslatableField($field);

        $locale ??= app()->getLocale();
        $locales = array_values(array_unique([$locale, ...static::fallbackLocales()]));
        $table = $this->newRelatedInstance(ModelTranslation::class)->getTable();

        $query->orderBy(
            $this->translationQuery($field)
                ->select('value')
                ->whereColumn($table . '.translatable_id', $this->getQualifiedKeyName())
                ->whereIn('locale', $locales)
                ->orderByRaw('case when locale = ? then 0 else 1 end', [$locale])
                ->limit(1),
            $direction,
        );

        return $query;
    }

    /**
     * Locales translate() falls back to: the default language, then app.fallback_locale.
     *
     * @return list<string>
     */
    public static function fallbackLocales(): array
    {
        $locales = [];

        try {
            $default = app(LanguageRepositoryInterface::class)->getDefaultLanguage();
        } catch (QueryException) {
            $default = null;
        }

        if ($default !== null) {
            $locales[] = $default->language_code;
        }

        $fallback = config('app.fallback_locale');

        if (is_string($fallback) && $fallback !== '') {
            $locales[] = $fallback;
        }

        return array_values(array_unique($locales));
    }

    /**
     * @return list<string>
     */
    protected static function activeLocales(): array
    {
        try {
            return app(LanguageRepositoryInterface::class)->getActiveLanguages()
                ->map(fn (Language $language) => $language->language_code)
                ->values()
                ->all();
        } catch (QueryException) {
            return [];
        }
    }

    protected function persistPendingTranslations(): void
    {
        if ($this->pendingTranslations === []) {
            return;
        }

        $type = $this->getMorphClass();
        $id = (string) $this->getKey();
        $now = $this->freshTimestampString();
        $rows = [];
        $deletes = [];

        foreach ($this->pendingTranslations as $locale => $fields) {
            foreach ($fields as $field => $value) {
                if ($value === null) {
                    $deletes[$locale][] = $field;

                    continue;
                }

                $rows[] = [
                    'translatable_type' => $type,
                    'translatable_id' => $id,
                    'locale' => $locale,
                    'field' => $field,
                    'value' => $value,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }
        }

        $this->getConnection()->transaction(function () use ($rows, $deletes): void {
            foreach ($deletes as $locale => $fields) {
                $this->translations()->getQuery()->where('locale', $locale)->whereIn('field', $fields)->delete();
            }

            if ($rows !== []) {
                ModelTranslation::query()->upsert(
                    $rows,
                    ['translatable_type', 'translatable_id', 'locale', 'field'],
                    ['value', 'updated_at'],
                );
            }
        });

        $this->pendingTranslations = [];
        $this->unsetRelation('translations');
    }

    protected function storedTranslation(string $field, string $locale): ?string
    {
        if (array_key_exists($locale, $this->pendingTranslations) && array_key_exists($field, $this->pendingTranslations[$locale])) {
            return $this->pendingTranslations[$locale][$field];
        }

        return $this->storedTranslations()[$locale][$field] ?? null;
    }

    /**
     * @return array<string, array<string, string>>
     */
    protected function storedTranslations(): array
    {
        if (!$this->exists) {
            return [];
        }

        $values = [];

        foreach ($this->getRelationValue('translations') ?? [] as $translation) {
            /** @var ModelTranslation $translation */
            $values[$translation->locale][$translation->field] = $translation->value;
        }

        return $values;
    }

    /**
     * @return Builder<ModelTranslation>
     */
    protected function translationQuery(string $field): Builder
    {
        return ModelTranslation::query()
            ->where('translatable_type', $this->getMorphClass())
            ->where('field', $field);
    }

    protected function assertTranslatableField(string $field): void
    {
        if (!static::isTranslatableField($field)) {
            throw new InvalidArgumentException(sprintf('"%s" is not a translatable field of %s.', $field, static::class));
        }
    }

    protected function assertLocale(string $locale): void
    {
        if (!TranslationPath::isValidLocale($locale)) {
            throw new InvalidArgumentException(sprintf('"%s" is not a valid locale.', $locale));
        }
    }
}
