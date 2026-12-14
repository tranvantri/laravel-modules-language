<?php

namespace Nwidart\Modules\Language\Services;

use Illuminate\Contracts\Config\Repository as Config;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\QueryException;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Date;
use Illuminate\Translation\FileLoader;
use Nwidart\Modules\Language\Contracts\TranslationManagerInterface;
use Nwidart\Modules\Language\Models\Translation;
use Nwidart\Modules\Language\Support\LanguageCache;

class TranslationManager implements TranslationManagerInterface
{
    public function __construct(
        protected DatabaseTranslationLoader $loader,
        protected LanguageCache $cache,
        protected Filesystem $files,
        protected Config $config,
    ) {
    }

    public function put(string $locale, string $group, string $key, string $value, string $namespace = '*'): Translation
    {
        return Translation::query()->updateOrCreate(
            ['locale' => $locale, 'namespace' => $namespace, 'group' => $group, 'key' => $key],
            ['value' => $value],
        );
    }

    public function putJson(string $locale, string $key, string $value): Translation
    {
        return $this->put($locale, Translation::JSON_GROUP, $key, $value);
    }

    public function forget(string $locale, string $group, string $key, string $namespace = '*'): bool
    {
        $translation = Translation::query()
            ->where('locale', $locale)
            ->where('namespace', $namespace)
            ->where('group', $group)
            ->where('key', $key)
            ->first();

        return (bool) $translation?->delete();
    }

    public function lines(string $locale, string $group, string $namespace = '*'): array
    {
        return $this->flatten($this->loader->load($locale, $group, $namespace), $group, $namespace);
    }

    public function overrides(string $locale, string $group, string $namespace = '*'): array
    {
        return $this->loader->overrides($locale, $group, $namespace);
    }

    public function groups(): array
    {
        $groups = [];

        foreach ($this->discoverFiles() as $namespace => $byGroup) {
            $groups[$namespace] = array_keys($byGroup);
        }

        foreach ($this->databaseGroups() as $row) {
            $groups[$row['namespace']][] = $row['group'];
        }

        foreach ($groups as $namespace => $list) {
            $list = array_values(array_unique($list));
            sort($list);
            $groups[$namespace] = $list;
        }

        ksort($groups);

        return $groups;
    }

    public function locales(): array
    {
        $locales = [];

        foreach ($this->discoverFiles() as $byGroup) {
            foreach ($byGroup as $groupLocales) {
                array_push($locales, ...$groupLocales);
            }
        }

        try {
            $stored = Translation::query()->toBase()->distinct()->pluck('locale')->all();
            array_push($locales, ...array_map('strval', $stored));
        } catch (QueryException) {
            // Not migrated yet.
        }

        $locales = array_values(array_unique($locales));
        sort($locales);

        return $locales;
    }

    public function missing(string $locale, string $sourceLocale, array $namespaces = []): array
    {
        $missing = [];

        foreach ($this->groups() as $namespace => $groups) {
            if (!$this->namespaceSelected($namespace, $namespaces)) {
                continue;
            }

            foreach ($groups as $group) {
                $source = $this->lines($sourceLocale, $group, $namespace);
                $target = $this->lines($locale, $group, $namespace);

                $keys = array_keys(array_diff_key(
                    array_filter($source, fn ($value) => $value !== ''),
                    array_filter($target, fn ($value) => $value !== ''),
                ));

                if ($keys !== []) {
                    $missing[$namespace][$group] = array_map('strval', $keys);
                }
            }
        }

        return $missing;
    }

    public function import(array $namespaces = [], bool $overwrite = false): int
    {
        $files = $this->loader->fileLoader();
        $now = Date::now();
        $rows = [];

        foreach ($this->discoverFiles() as $namespace => $byGroup) {
            if (!$this->namespaceSelected($namespace, $namespaces)) {
                continue;
            }

            foreach ($byGroup as $group => $locales) {
                foreach ($locales as $locale) {
                    $lines = $this->flatten($files->load($locale, $group, $namespace), $group, $namespace);

                    foreach ($lines as $key => $value) {
                        $rows[] = [
                            'locale' => $locale,
                            'namespace' => $namespace,
                            'group' => $group,
                            'key' => $key,
                            'value' => $value,
                            'created_at' => $now,
                            'updated_at' => $now,
                        ];
                    }
                }
            }
        }

        $written = 0;
        $chunkSize = max(1, (int) $this->config->get('modules-language.import_chunk_size', 500));
        $query = fn () => Translation::query()->toBase();

        $this->connection()->transaction(function () use ($rows, $chunkSize, $overwrite, $query, &$written) {
            foreach (array_chunk($rows, $chunkSize) as $chunk) {
                $written += $overwrite
                    ? $query()->upsert($chunk, ['locale', 'namespace', 'group', 'key'], ['value', 'updated_at'])
                    : $query()->insertOrIgnore($chunk);
            }
        });

        $this->flushCache();

        return $written;
    }

    public function flushCache(): void
    {
        $this->cache->flush();

        if (app()->resolved('translator') && method_exists(app('translator'), 'setLoaded')) {
            app('translator')->setLoaded([]);
        }
    }

    /**
     * Groups and locales that exist as language files.
     *
     * @return array<string, array<string, list<string>>> namespace => group => locales
     */
    protected function discoverFiles(): array
    {
        $found = [];
        $loader = $this->loader->fileLoader();

        $paths = $loader instanceof FileLoader ? $loader->paths() : [];
        $jsonPaths = $loader instanceof FileLoader ? $loader->jsonPaths() : [];

        foreach ($paths as $path) {
            $this->discoverPhpGroups($found, Translation::DEFAULT_NAMESPACE, $path);

            // lang/vendor/{namespace}/{locale}/{group}.php overrides.
            foreach ($this->directories($path . '/vendor') as $namespace) {
                $this->discoverPhpGroups($found, $namespace, $path . '/vendor/' . $namespace);
            }
        }

        foreach ($loader->namespaces() as $namespace => $hint) {
            $this->discoverPhpGroups($found, (string) $namespace, $hint);
        }

        foreach (array_merge($paths, $jsonPaths) as $path) {
            if (!$this->files->isDirectory($path)) {
                continue;
            }

            foreach ($this->files->glob($path . '/*.json') ?: [] as $file) {
                $found[Translation::DEFAULT_NAMESPACE][Translation::JSON_GROUP][] = pathinfo($file, PATHINFO_FILENAME);
            }
        }

        foreach ($found as $namespace => $byGroup) {
            foreach ($byGroup as $group => $locales) {
                $found[$namespace][$group] = array_values(array_unique($locales));
            }
        }

        return $found;
    }

    /**
     * @param array<string, array<string, list<string>>> $found
     */
    protected function discoverPhpGroups(array &$found, string $namespace, string $path): void
    {
        foreach ($this->directories($path) as $locale) {
            if ($locale === 'vendor') {
                continue;
            }

            $localePath = $path . '/' . $locale;

            foreach ($this->files->allFiles($localePath) as $file) {
                if ($file->getExtension() !== 'php') {
                    continue;
                }

                // lang/en/admin/users.php => group "admin/users".
                $relative = str_replace(DIRECTORY_SEPARATOR, '/', $file->getRelativePathname());
                $group = substr($relative, 0, -4);

                $found[$namespace][$group][] = $locale;
            }
        }
    }

    /**
     * @return list<string>
     */
    protected function directories(string $path): array
    {
        if (!$this->files->isDirectory($path)) {
            return [];
        }

        return array_map('basename', $this->files->directories($path));
    }

    /**
     * @return list<array{namespace: string, group: string}>
     */
    protected function databaseGroups(): array
    {
        try {
            return Translation::query()
                ->toBase()
                ->select(['namespace', 'group'])
                ->distinct()
                ->get()
                ->map(fn ($row) => ['namespace' => (string) $row->namespace, 'group' => (string) $row->group])
                ->all();
        } catch (QueryException) {
            return [];
        }
    }

    /**
     * @param array<array-key, mixed> $lines
     * @return array<string, string>
     */
    protected function flatten(array $lines, string $group, string $namespace): array
    {
        // JSON keys are whole sentences and may contain dots: never split them.
        if ($group !== Translation::JSON_GROUP || $namespace !== Translation::DEFAULT_NAMESPACE) {
            $lines = Arr::dot($lines);
        }

        $flat = [];

        foreach ($lines as $key => $value) {
            if (is_scalar($value)) {
                $flat[(string) $key] = (string) $value;
            }
        }

        return $flat;
    }

    /**
     * @param string[] $namespaces
     */
    protected function namespaceSelected(string $namespace, array $namespaces): bool
    {
        return $namespaces === [] || in_array($namespace, $namespaces, true);
    }

    protected function connection(): ConnectionInterface
    {
        return (new Translation())->getConnection();
    }
}
