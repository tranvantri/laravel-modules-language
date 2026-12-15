<?php

namespace Nwidart\Modules\Language\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Nwidart\Modules\Language\Contracts\Entity;
use Nwidart\Modules\Language\Database\Factories\LanguageFactory;
use Nwidart\Modules\Language\Observers\LanguageObserver;
use Nwidart\Modules\Language\Traits\EntityTrait;

/**
 * The table name comes from config (modules-language.tables.languages), so it
 * is resolved in getTable() rather than with the #[Table] attribute.
 *
 * @property int $id
 * @property string $name
 * @property string $language_code
 * @property string $direction
 * @property bool $is_default
 * @property bool $is_active
 */
#[Fillable([
    'language_code',
    'name',
    'direction',
    'is_default',
    'is_active',
])]
#[ObservedBy(LanguageObserver::class)]
#[UseFactory(LanguageFactory::class)]
class Language extends Model implements Entity
{
    /** @use HasFactory<LanguageFactory> */
    use HasFactory;
    use EntityTrait;

    public const string ENTITY_TYPE = 'language';

    public function getTable(): string
    {
        return config('modules-language.tables.languages', 'languages');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_default' => 'boolean',
            'is_active' => 'boolean',
        ];
    }
}
