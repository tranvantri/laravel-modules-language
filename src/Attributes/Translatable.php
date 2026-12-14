<?php

namespace Nwidart\Modules\Language\Attributes;

use Attribute;

/**
 * Fields of a model whose values are stored per locale (see HasTranslations).
 */
#[Attribute(Attribute::TARGET_CLASS)]
final readonly class Translatable
{
    /**
     * @param array<int, string> $fields
     */
    public function __construct(public array $fields)
    {
    }
}
