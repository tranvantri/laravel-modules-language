<?php

namespace Nwidart\Modules\Language\Traits;

/**
 * Implements Entity for an Eloquent model that defines an ENTITY_TYPE constant.
 *
 * @mixin \Illuminate\Database\Eloquent\Model
 */
trait EntityTrait
{
    public function entityId(): int
    {
        return (int) $this->getKey();
    }

    public function entityType(): string
    {
        return static::ENTITY_TYPE;
    }
}