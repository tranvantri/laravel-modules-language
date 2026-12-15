<?php

namespace Nwidart\Modules\Language\Tests\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Nwidart\Modules\Language\Attributes\TranslatedSlug;
use Nwidart\Modules\Language\Attributes\Translatable;
use Nwidart\Modules\Language\Concerns\HasTranslatedSlugs;
use Nwidart\Modules\Language\Concerns\HasTranslations;

#[Fillable(['status', 'title', 'body'])]
#[Translatable(['title', 'slug', 'body'])]
#[TranslatedSlug('slug', from: 'title')]
class Article extends Model
{
    use HasTranslations;
    use HasTranslatedSlugs;
}
