<?php

namespace Nwidart\Modules\Language\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Nwidart\Modules\Language\Contracts\Entity;
use Nwidart\Modules\Language\Database\Factories\LanguageFactory;
use Nwidart\Modules\Language\Support\LanguageCache;
use Nwidart\Modules\Language\Traits\EntityTrait;

/**
 * @property int $id
 * @property string $name
 * @property string $language_code
 * @property string $charset
 * @property string $direction
 * @property bool $is_default
 * @property bool $is_active
 * @property bool $is_master
 * @property string $version
 * @property int $store_id
 */
class Language extends Model implements Entity
{
    /** @use HasFactory<LanguageFactory> */
    use HasFactory;
    use EntityTrait;

    public const ENTITY_TYPE = 'language';

    /** @var list<string> */
    protected $fillable = [
        'language_code',
        'name',
        'charset',
        'version',
        'direction',
        'is_default',
        'is_active',
        'is_master',
        'store_id',
    ];

    /** @var array<string, string> */
    protected $casts = [
        'is_default' => 'boolean',
        'is_active' => 'boolean',
        'is_master' => 'boolean',
        'store_id' => 'integer',
    ];

    public function getTable(): string
    {
        return config('modules-language.tables.languages', 'languages');
    }

    protected static function booted(): void
    {
        static::saved(function (self $language) {
            // Only one default language per store.
            if ($language->is_default && ($language->wasRecentlyCreated || $language->wasChanged('is_default'))) {
                static::query()
                    ->whereKeyNot($language->getKey())
                    ->where('store_id', $language->store_id)
                    ->where('is_default', true)
                    ->update(['is_default' => false]);
            }

            app(LanguageCache::class)->forgetLanguages();
        });

        static::deleted(function () {
            app(LanguageCache::class)->forgetLanguages();
        });
    }

    protected static function newFactory(): LanguageFactory
    {
        return LanguageFactory::new();
    }
}
