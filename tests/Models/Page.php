<?php

namespace Nwidart\Modules\Language\Tests\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Nwidart\Modules\Language\Attributes\Translatable;
use Nwidart\Modules\Language\Concerns\HasTranslations;

#[Translatable(['title'])]
class Page extends Model
{
    use HasTranslations;
    use HasUuids;
}
