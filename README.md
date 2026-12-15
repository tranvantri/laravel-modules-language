# laravel-modules-language

Database translations for Laravel 13 modular apps, built for editing translations in an admin panel.

Works with [nwidart/laravel-modules](https://github.com/nWidart/laravel-modules) or any home-made module structure: nothing beyond Laravel itself is required.

- Language files stay the source: Laravel, vendor, module and app lines work as usual.
- Rows in the database override file lines per locale, namespace, group and key.
- Database lines are cached per group; saving or deleting a line clears exactly that group.
- Import (files → database) and export (database → files) in both directions; on a duplicate key the source wins, keys that exist only on the target side are kept.
- Translated model content (posts, pages, products...): any model stores chosen fields per locale, with fallback to the default language, per-locale slugs and form validation rules.

## Install

```bash
composer require tranvantri/laravel-modules-language
php artisan migrate
```

Requires PHP 8.3+ and Laravel 13.17+. The service provider is discovered automatically.

`php artisan migrate` creates the `languages`, `language_translations` and `language_model_translations` tables.
Coming from an older version, the same migration copies the rows of the old `phrases` table into
`language_translations` (one row per locale) and leaves `phrases` in place for you to drop.

Optionally publish the config:

```bash
php artisan vendor:publish --provider="Nwidart\Modules\Language\LanguageServiceProvider" --tag=config
```

| Key | Default | |
|---|---|---|
| `cache.enabled` | `true` (`MODULES_LANGUAGE_CACHE`) | Cache database lines per group |
| `cache.store` | default store (`MODULES_LANGUAGE_CACHE_STORE`) | Any cache store, no tag support needed |
| `cache.ttl` | 7 days | `null` keeps entries until they are invalidated |
| `tables.translations` | `language_translations` | |
| `tables.languages` | `languages` | |
| `tables.model_translations` | `language_model_translations` | Translated model fields |
| `import_chunk_size` | `500` | Rows per query when importing |
| `export_path` | `lang_path()` | Where application lines are exported; module lines go to the module's own lang folder |

## Modules

Each module registers its language folder under a namespace, the standard Laravel way:

```php
// app/Modules/Vehicle/Providers/VehicleServiceProvider.php
public function boot(): void
{
    $this->loadTranslationsFrom(__DIR__.'/../lang', 'vehicle');
}
```

Files in `app/Modules/Vehicle/lang/{en,vi}/messages.php` are then used as
`__('vehicle::messages.created')` and edited in the admin under namespace `vehicle`.
nwidart/laravel-modules does the same through its module service providers.

## Concepts

| Translation call | locale | namespace | group | key |
|---|---|---|---|---|
| `__('messages.nested.title')` | app locale | `*` | `messages` | `nested.title` |
| `__('admin/users.title')` (`lang/en/admin/users.php`) | | `*` | `admin/users` | `title` |
| `__('blog::post.title')` (module) | | `blog` | `post` | `title` |
| `__('Save changes.')` (`lang/vi.json`) | | `*` | `*` | `Save changes.` |

## Admin usage

```php
use Nwidart\Modules\Language\Contracts\TranslationManagerInterface;

$manager = app(TranslationManagerInterface::class);

$manager->groups();                          // ['*' => ['*', 'admin/users', 'messages', ...], 'blog' => ['post']]
$manager->locales();                         // ['en', 'vi']
$manager->lines('vi', 'post', 'blog');       // what users see: files + database, keyed by dotted key
$manager->overrides('vi', 'post', 'blog');   // only what the admin changed
$manager->missing('vi', 'en');               // keys translated in en but not in vi

$manager->put('vi', 'post', 'title', 'Tiêu đề', 'blog');
$manager->putJson('vi', 'Save changes.', 'Lưu thay đổi.');
$manager->forget('vi', 'post', 'title', 'blog'); // back to the file line
```

Changes are visible on the next translation call, including in the same request.
Editing the `Translation` model directly with Eloquent clears the cache the same way.
Rows written with raw SQL or the query builder need `$manager->flushCache()` or
`php artisan modules:language-cache-clear`.

### Languages

```php
use Nwidart\Modules\Language\Contracts\LanguageRepositoryInterface;

$languages = app(LanguageRepositoryInterface::class);

$languages->getOptions(true);      // ['en' => 'English', 'vi' => 'Tiếng Việt'] (active only)
$languages->getActiveLanguages();
$languages->getDefaultLanguage();  // setting a language as default unsets the previous one
$languages->findByCode('vi');
```

The list is cached and refreshed when a `Language` is saved or deleted.

## Import and export

| | Source → target | Duplicate key (default) | With `keep-existing` |
|---|---|---|---|
| Import | files → database | file value wins | database value kept |
| Export | database → files | database value wins | file value kept |

Keys that exist only on the target side are always kept: both directions merge, they never replace a
whole group. Export never changes database rows; import never changes files.

```bash
php artisan modules:language-file-to-database
php artisan modules:language-file-to-database --filters=vehicle --filters='*' --locales=vi
php artisan modules:language-file-to-database --keep-existing

php artisan modules:language-database-to-file
php artisan modules:language-database-to-file --filters=vehicle --locales=vi
php artisan modules:language-database-to-file --keep-existing

# Clear only this package's cache.
php artisan modules:language-cache-clear
```

```php
$manager->import(namespaces: ['vehicle'], locales: ['vi'], overwrite: true);   // int rows written

$result = $manager->export(namespaces: ['vehicle'], locales: ['vi'], overwrite: true);
$result->files;    // files written
$result->lines;    // database lines exported
$result->skipped;  // e.g. namespaces with no lang folder registered
```

`exportTo($directory, ...)` writes the same merged files below another directory instead
of in place, at their path relative to the project (`lang/vi/messages.php`,
`app/Modules/Blog/lang/vi/post.php`). The language files are not changed: zip the
directory to offer it as a download from an admin screen.

Export writes:

| Namespace / group | File |
|---|---|
| `*` / `messages` | `lang/vi/messages.php` |
| `*` / `admin/users` | `lang/vi/admin/users.php` |
| `*` / `*` (JSON) | `lang/vi.json` |
| `vehicle` / `messages` | the folder given to `loadTranslationsFrom(..., 'vehicle')`, e.g. `app/Modules/Vehicle/lang/vi/messages.php` |

Dotted keys become nested arrays, files are written atomically (temporary file + rename), and a
target file that does not contain a translation array stops the export instead of being overwritten.
A namespace without a registered lang folder is skipped and reported. Locale, namespace and group
names are restricted to letters, digits, `_`, `-` (and `/` between group segments), so database
content can never write outside the lang folders; `put()` rejects other names.

A typical flow: translators edit in the admin on staging, `modules:language-database-to-file`
writes the files, the files are committed and deployed, so every environment (CI, tests, a fresh
database) has the translations.

## Translatable models

Interface strings live in language files; content that admins write (blog posts,
pages, products, categories...) lives in the database. Any model can store chosen
fields per locale in the shared `language_model_translations` table. The fields are
not columns of the model's own table.

```php
use Nwidart\Modules\Language\Attributes\Translatable;
use Nwidart\Modules\Language\Attributes\TranslatedSlug;
use Nwidart\Modules\Language\Concerns\HasTranslatedSlugs;
use Nwidart\Modules\Language\Concerns\HasTranslations;

#[Translatable(['title', 'slug', 'excerpt', 'body'])]
#[TranslatedSlug('slug', from: 'title')]   // optional
class Post extends Model
{
    use HasTranslations;
    use HasTranslatedSlugs;                  // optional
}
```

Integer and UUID keys both work.

| | |
|---|---|
| `$post->fillTranslations(['en' => [...], 'vi' => [...]])->save()` | Set several locales; written on `save()` |
| `$post->setTranslations('vi', ['title' => '...'])`, `setTranslation('title', 'vi', '...')` | One locale / one field; an empty value deletes it |
| `$post->forgetLocale('vi')->save()` | Remove a language from the model |
| `$post->title`, `$post->title = '...'` | Read / write in the current locale |
| `$post->translate('title', 'vi')` | Falls back to the default language, then `app.fallback_locale`; pass `false` as third argument to disable |
| `$post->translatedLocaleFor('title')` | The locale the value actually came from (to show "not translated yet") |
| `$post->displayLocale()` | One locale for the whole model (current locale if it has content, else the fallback), so a page does not mix languages |
| `$post->getTranslations()`, `translatedLocales()`, `missingLocales()` | For admin screens; `missingLocales()` lists active languages without content |
| `Post::whereTranslation('slug', $slug, 'vi')` | Find by a translated value |
| `Post::orderByTranslation('title')` | Sort, using the default language where a locale is missing |
| `Post::withTranslations()` | Eager load only the current locale and its fallbacks; `with('translations')` loads all |

`#[TranslatedSlug]` makes the slug from the source field when it is empty and keeps it
unique per model type and locale (`hello`, `hello-2`). Latin text becomes ASCII
(`Xin chào` → `xin-chao`); other scripts keep their letters (`こんにちは-世界`).
A slug that was set stays when the title changes.

Validation for a form that posts `translations[{locale}][{field}]`:

```php
use Nwidart\Modules\Language\Support\TranslationRules;

public function rules(): array
{
    return [
        'status' => ['required', 'in:draft,published'],
        ...TranslationRules::make([
            'title' => 'required|string|max:255',
            'slug' => 'nullable|string|max:255',
            'body' => 'required|string',
        ]),
    ];
}

public function attributes(): array
{
    return TranslationRules::attributes(['title', 'slug', 'body']);
}
```

The rules apply as written to the default language. Every other active language is
optional as a whole; once one of its fields is filled, its required fields are
required. Locales that are not active and unknown fields are rejected.

## Upgrading from the `phrases` table

The `create_language_translations_table` migration copies every row of the old
`phrases` table (one JSON column per key) into one row per locale. The old table is
left in place; drop it once you have checked the data. `Phrase`, `TranslationInterface`,
`TranslationRepository` and the custom `Translator` were removed: use
`TranslationManagerInterface` instead. `spatie/laravel-translatable` is no longer required.

## Testing

```bash
composer test
composer analyse
```

The suite runs on sqlite in memory. To run it on MySQL:

```bash
TEST_DB_CONNECTION=mysql TEST_DB_PORT=33416 TEST_DB_DATABASE=modules_language_test TEST_DB_USERNAME=demo TEST_DB_PASSWORD=secret composer test
```
