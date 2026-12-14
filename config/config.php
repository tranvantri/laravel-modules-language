<?php

use Nwidart\Modules\Language\Commands\ClearTranslationCacheCommand;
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
    ],

    /*
    |--------------------------------------------------------------------------
    | Import
    |--------------------------------------------------------------------------
    |
    | Number of rows written per query by the import command.
    |
    */
    'import_chunk_size' => 500,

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
        ClearTranslationCacheCommand::class,
    ],
];
