<?php

namespace Nwidart\Modules\Language\Contracts;

use Nwidart\Modules\Language\Models\Translation;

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
     * Lines that already exist in the database are kept unless $overwrite is true,
     * so edits made in the admin survive a new import.
     *
     * @param string[] $namespaces Only these namespaces ("*" for the application); empty means all.
     * @return int Number of rows written.
     */
    public function import(array $namespaces = [], bool $overwrite = false): int;

    /**
     * Drop every cached translation.
     */
    public function flushCache(): void;
}
