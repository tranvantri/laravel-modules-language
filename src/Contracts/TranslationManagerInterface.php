<?php

namespace Nwidart\Modules\Language\Contracts;

use Nwidart\Modules\Language\Models\Translation;
use Nwidart\Modules\Language\Support\ExportResult;

/**
 * What an admin screen needs to manage translations.
 *
 * Namespace "*" is the application (lang/); any other namespace is a module or
 * package (blog::post.title). Group "*" in namespace "*" is the JSON file
 * (lang/vi.json).
 */
interface TranslationManagerInterface
{
    /**
     * Create or replace the database line that overrides the file line.
     *
     * @throws \InvalidArgumentException When locale, group or namespace is not a safe file name.
     */
    public function put(string $locale, string $group, string $key, string $value, string $namespace = '*'): Translation;

    /**
     * Same as put() for a JSON translation (__('Some sentence')).
     */
    public function putJson(string $locale, string $key, string $value): Translation;

    /**
     * Delete the database line, so the file line (if any) is used again.
     */
    public function forget(string $locale, string $group, string $key, string $namespace = '*'): bool;

    /**
     * Every line of a group as the application sees it (files + database), keyed by dotted key.
     *
     * @return array<string, string>
     */
    public function lines(string $locale, string $group, string $namespace = '*'): array;

    /**
     * Only the lines of a group that are stored in the database, keyed by dotted key.
     *
     * @return array<string, string>
     */
    public function overrides(string $locale, string $group, string $namespace = '*'): array;

    /**
     * Every namespace and group found in the language files and the database.
     *
     * @return array<string, list<string>> namespace => groups
     */
    public function groups(): array;

    /**
     * Every locale found in the language files and the database.
     *
     * @return list<string>
     */
    public function locales(): array;

    /**
     * Keys that have a line in $sourceLocale but not in $locale.
     *
     * @param string[] $namespaces Only these namespaces; empty means all.
     * @return array<string, array<string, list<string>>> namespace => group => keys
     */
    public function missing(string $locale, string $sourceLocale, array $namespaces = []): array;

    /**
     * Copy lines from the language files into the database.
     *
     * A key that exists on both sides takes the file value; pass $overwrite
     * false to keep the database value instead. Database lines that have no
     * file line are never touched.
     *
     * @param string[] $namespaces Only these namespaces ("*" for the application); empty means all.
     * @param string[] $locales Only these locales; empty means all.
     * @return int Number of rows written.
     */
    public function import(array $namespaces = [], array $locales = [], bool $overwrite = true): int;

    /**
     * Write database lines into the language files.
     *
     * Application lines go to lang/ (or modules-language.export_path), module
     * lines to the folder the module registered with loadTranslationsFrom().
     * A key that exists on both sides takes the database value; pass $overwrite
     * false to keep the file value instead. File lines that have no database
     * line are never touched. Database rows are not changed.
     *
     * @param string[] $namespaces Only these namespaces ("*" for the application); empty means all.
     * @param string[] $locales Only these locales; empty means all.
     */
    public function export(array $namespaces = [], array $locales = [], bool $overwrite = true): ExportResult;

    /**
     * Same as export(), but the merged files are written below $directory
     * instead of in place, at their path relative to the project
     * (lang/vi/messages.php, app/Modules/Blog/lang/vi/post.php). The language
     * files themselves are not changed. Use it to offer the files as a download.
     *
     * @param string[] $namespaces
     * @param string[] $locales
     */
    public function exportTo(string $directory, array $namespaces = [], array $locales = [], bool $overwrite = true): ExportResult;

    /**
     * Drop every cached translation.
     */
    public function flushCache(): void;
}
