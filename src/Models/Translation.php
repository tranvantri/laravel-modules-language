<?php

namespace Nwidart\Modules\Language\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Model;
use Nwidart\Modules\Language\Observers\TranslationObserver;

/**
 * One translated line for one locale. It overrides the line with the same
 * locale, namespace, group and key from the language files.
 *
 * namespace "*" is the application (lang/), any other value is a module or
 * package namespace (blog::post.title). group "*" with namespace "*" is a JSON
 * translation (__('Some sentence')).
 *
 * The table name comes from config (modules-language.tables.translations), so
 * it is resolved in getTable() rather than with the #[Table] attribute.
 *
 * @property int $id
 * @property string $locale
 * @property string $namespace
 * @property string $group
 * @property string $key
 * @property string $value
 */
#[Fillable(['locale', 'namespace', 'group', 'key', 'value'])]
#[ObservedBy(TranslationObserver::class)]
class Translation extends Model
{
    public const string DEFAULT_NAMESPACE = '*';

    public const string JSON_GROUP = '*';

    /** @var array<string, mixed> */
    protected $attributes = [
        'namespace' => self::DEFAULT_NAMESPACE,
    ];

    public function getTable(): string
    {
        return config('modules-language.tables.translations', 'language_translations');
    }

    /**
     * Lines stored for one group, keyed by dotted key.
     *
     * @return array<string, string>
     */
    public static function linesFor(string $locale, string $group, string $namespace): array
    {
        return static::query()
            ->toBase()
            ->where('locale', $locale)
            ->where('namespace', $namespace)
            ->where('group', $group)
            ->pluck('value', 'key')
            ->all();
    }
}
