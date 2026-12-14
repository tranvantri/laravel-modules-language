<?php

namespace Nwidart\Modules\Language\Attributes;

use Attribute;

/**
 * A translatable slug field filled from another translatable field and kept
 * unique per model type and locale (see HasTranslatedSlugs).
 */
#[Attribute(Attribute::TARGET_CLASS | Attribute::IS_REPEATABLE)]
final readonly class TranslatedSlug
{
    public function __construct(
        public string $field = 'slug',
        public string $from = 'title',
        public int $maxLength = 200,
    ) {
    }
}
