<?php

namespace Nwidart\Modules\Language\Models;

use Illuminate\Database\Eloquent\Model;
use Nwidart\Modules\Language\Support\LanguageCache;

/**
 * One translated line for one locale. It overrides the line with the same
 * locale, namespace, group and key from the language files.
 *
 * namespace "*" is the application (lang/), any other value is a module or
 * package namespace (blog::post.title). group "*" with namespace "*" is a JSON
 * translation (__('Some sentence')).
 *
 * @property int $id
 * @property string $locale
 * @property string $namespace
 * @property string $group
 * @property string $key
 * @property string $value
 */
class Translation extends Model
{
    public const DEFAULT_NAMESPACE = '*';

    public const JSON_GROUP = '*';

    /** @var list<string> */
    protected $fillable = [
        'locale',
        'namespace',
        'group',
        'key',
        'value',
    ];

    /** @var array<string, mixed> */
    protected $attributes = [
        'namespace' => self::DEFAULT_NAMESPACE,
    ];

    public function getTable(): string
    {
        return config('modules-language.tables.translations', 'language_translations');
    }

    protected static function booted(): void
    {
        static::saved(function (self $translation) {
            $translation->forgetCachedGroups();
        });

        static::deleted(function (self $translation) {
            $translation->forgetCachedGroups();
        });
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

    protected function forgetCachedGroups(): void
    {
        $cache = app(LanguageCache::class);

        $cache->forgetGroup($this->locale, $this->namespace, $this->group);

        if ($this->wasChanged(['locale', 'namespace', 'group'])) {
            $cache->forgetGroup(
                (string) $this->getOriginal('locale'),
                (string) $this->getOriginal('namespace'),
                (string) $this->getOriginal('group'),
            );
        }

        // The translator keeps loaded groups for the rest of the request.
        if (app()->resolved('translator') && method_exists(app('translator'), 'setLoaded')) {
            app('translator')->setLoaded([]);
        }
    }
}
