<?php

use Nwidart\Modules\Language\Commands\ClearTranslationCacheCommand;
use Nwidart\Modules\Language\Commands\LanguageDatabaseToFileCommand;
use Nwidart\Modules\Language\Commands\LanguageFileToDatabaseCommand;

return [

    /*
    |--------------------------------------------------------------------------
    | Cache
    |--------------------------------------------------------------------------
    |
    | Translations stored in the database are cached per locale, namespace and
    | group. Saving or deleting a translation through the model or the
    | TranslationManager clears exactly the affected group, so the cache can
    | stay enabled in production. "store" null means the default cache store.
    | "ttl" is in seconds; null keeps entries until they are invalidated.
    |
    */
    'cache' => [
        'enabled' => env('MODULES_LANGUAGE_CACHE', true),
        'store' => env('MODULES_LANGUAGE_CACHE_STORE'),
        'prefix' => 'modules-language',
        'ttl' => 60 * 60 * 24 * 7,
    ],

    /*
    |--------------------------------------------------------------------------
    | Tables
    |--------------------------------------------------------------------------
    */
    'tables' => [
        'languages' => 'languages',
        'translations' => 'language_translations',
        // Translated model fields (HasTranslations), one row per model, locale and field.
        'model_translations' => 'language_model_translations',
    ],

    /*
    |--------------------------------------------------------------------------
    | Import / export
    |--------------------------------------------------------------------------
    |
    | import_chunk_size: rows written per query when importing files.
    | export_path: where application lines (namespace "*") are exported;
    | null means lang_path(). Module lines always go to the folder the module
    | registered with loadTranslationsFrom().
    |
    */
    'import_chunk_size' => 500,

    'export_path' => null,

    /*
    |--------------------------------------------------------------------------
    | Package commands
    |--------------------------------------------------------------------------
    |
    | Here you can define which commands will be visible and used in your
    | application. If for example you don't use some of the commands provided
    | you can simply comment them out.
    |
    */
    'commands' => [
        LanguageFileToDatabaseCommand::class,
        LanguageDatabaseToFileCommand::class,
        ClearTranslationCacheCommand::class,
    ],
];
