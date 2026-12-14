<?php

namespace Nwidart\Modules\Language\Support;

use InvalidArgumentException;
use Nwidart\Modules\Language\Models\Translation;

/**
 * Locale, namespace and group end up in file paths on export, so they are
 * restricted to safe characters: no "..", no absolute paths, no backslashes.
 */
final class TranslationPath
{
    private const string SEGMENT = '[A-Za-z0-9_-]+';

    public static function isValidLocale(string $locale): bool
    {
        return preg_match('/^' . self::SEGMENT . '$/', $locale) === 1;
    }

    public static function isValidNamespace(string $namespace): bool
    {
        return $namespace === Translation::DEFAULT_NAMESPACE
            || preg_match('/^[A-Za-z0-9_.-]+$/', $namespace) === 1 && !str_contains($namespace, '..');
    }

    /**
     * "messages", "admin/users", or "*" (JSON) in the application namespace.
     */
    public static function isValidGroup(string $group, string $namespace): bool
    {
        if ($group === Translation::JSON_GROUP) {
            return $namespace === Translation::DEFAULT_NAMESPACE;
        }

        return preg_match('/^' . self::SEGMENT . '(\/' . self::SEGMENT . ')*$/', $group) === 1;
    }

    /**
     * @throws InvalidArgumentException
     */
    public static function assertValid(string $locale, string $group, string $namespace): void
    {
        if (!self::isValidLocale($locale)) {
            throw new InvalidArgumentException("Invalid locale [{$locale}].");
        }

        if (!self::isValidNamespace($namespace)) {
            throw new InvalidArgumentException("Invalid translation namespace [{$namespace}].");
        }

        if (!self::isValidGroup($group, $namespace)) {
            throw new InvalidArgumentException("Invalid translation group [{$group}] for namespace [{$namespace}].");
        }
    }
}
