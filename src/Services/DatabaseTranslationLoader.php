<?php

namespace Nwidart\Modules\Language\Services;

use Illuminate\Contracts\Translation\Loader;
use Illuminate\Database\QueryException;
use Illuminate\Support\Arr;
use Illuminate\Translation\FileLoader;
use Nwidart\Modules\Language\Models\Translation;
use Nwidart\Modules\Language\Support\LanguageCache;

/**
 * Wraps Laravel's file loader: language files give the base lines, rows in the
 * translations table override them. Groups without rows cost one cache read.
 *
 * @mixin FileLoader
 */
class DatabaseTranslationLoader implements Loader
{
    public function __construct(
        protected Loader $files,
        protected LanguageCache $cache,
    ) {
    }

    /**
     * @param string $locale
     * @param string $group
     * @param string|null $namespace
     * @return array<array-key, mixed>
     */
    public function load($locale, $group, $namespace = null): array
    {
        $namespace = $namespace ?? Translation::DEFAULT_NAMESPACE;

        $lines = $this->files->load($locale, $group, $namespace);
        $overrides = $this->overrides($locale, $group, $namespace);

        if ($overrides === []) {
            return $lines;
        }

        if ($group === Translation::JSON_GROUP && $namespace === Translation::DEFAULT_NAMESPACE) {
            return array_replace($lines, $overrides);
        }

        return array_replace_recursive($lines, Arr::undot($overrides));
    }

    /**
     * Lines stored in the database for one group, keyed by dotted key.
     *
     * @return array<string, string>
     */
    public function overrides(string $locale, string $group, string $namespace = Translation::DEFAULT_NAMESPACE): array
    {
        try {
            return $this->cache->rememberGroup(
                $locale,
                $namespace,
                $group,
                fn () => Translation::linesFor($locale, $group, $namespace),
            );
        } catch (QueryException) {
            // Table not migrated yet (fresh install, during "migrate"): use the files.
            return [];
        }
    }

    /**
     * The wrapped loader that reads only language files.
     */
    public function fileLoader(): Loader
    {
        return $this->files;
    }

    public function addNamespace($namespace, $hint): void
    {
        $this->files->addNamespace($namespace, $hint);
    }

    public function addJsonPath($path): void
    {
        $this->files->addJsonPath($path);
    }

    /**
     * @return array<string, string>
     */
    public function namespaces(): array
    {
        return $this->files->namespaces();
    }

    /**
     * Forward FileLoader methods such as addPath(), paths() and jsonPaths().
     *
     * @param array<int, mixed> $arguments
     */
    public function __call(string $method, array $arguments): mixed
    {
        return $this->files->{$method}(...$arguments);
    }
}
