<?php

namespace Nwidart\Modules\Language\Relations;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Nwidart\Modules\Language\Models\ModelTranslation;

/**
 * translatable_id is a string column so integer and UUID keys share one table.
 * Keys are bound as strings so databases compare them without a cast and use the index.
 *
 * @template TDeclaringModel of Model
 * @extends MorphMany<ModelTranslation, TDeclaringModel>
 */
class TranslationsRelation extends MorphMany
{
    public function getParentKey()
    {
        $key = parent::getParentKey();

        return $key === null ? null : (string) $key;
    }

    public function addEagerConstraints(array $models)
    {
        $keys = array_map(strval(...), $this->getKeys($models, $this->localKey));

        $this->whereInEager('whereIn', $this->foreignKey, $keys, $this->getRelationQuery());
        $this->getRelationQuery()->where($this->morphType, $this->morphClass);
    }
}
