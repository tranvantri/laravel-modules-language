<?php

namespace Nwidart\Modules\Language\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * One translated field of one model in one locale.
 *
 * @property int $id
 * @property string $translatable_type
 * @property string $translatable_id
 * @property string $locale
 * @property string $field
 * @property string $value
 */
#[Fillable(['translatable_type', 'translatable_id', 'locale', 'field', 'value'])]
class ModelTranslation extends Model
{
    public function getTable(): string
    {
        return config('modules-language.tables.model_translations', 'language_model_translations');
    }

    /**
     * @return MorphTo<Model, $this>
     */
    public function translatable(): MorphTo
    {
        return $this->morphTo();
    }
}
