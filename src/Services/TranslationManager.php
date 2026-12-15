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
use Nwidart\Modules\Language\Support\ExportResult;
use Nwidart\Modules\Language\Support\LanguageCache;
use Nwidart\Modules\Language\Support\TranslationPath;
use RuntimeException;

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
        TranslationPath::assertValid($locale, $group, $namespace);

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

    public function import(array $namespaces = [], array $locales = [], bool $overwrite = true): int
    {
        $files = $this->loader->fileLoader();
        $now = Date::now();
        $rows = [];

        foreach ($this->discoverFiles() as $namespace => $byGroup) {
            if (!$this->namespaceSelected($namespace, $namespaces)) {
                continue;
            }

            foreach ($byGroup as $group => $groupLocales) {
                foreach ($groupLocales as $locale) {
                    if ($locales !== [] && !in_array($locale, $locales, true)) {
                        continue;
                    }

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

    public function export(array $namespaces = [], array $locales = [], bool $overwrite = true): ExportResult
    {
        return $this->writeExport($namespaces, $locales, $overwrite, null);
    }

    public function exportTo(string $directory, array $namespaces = [], array $locales = [], bool $overwrite = true): ExportResult
    {
        return $this->writeExport($namespaces, $locales, $overwrite, rtrim($directory, '/'));
    }

    /**
     * @param string[] $namespaces
     * @param string[] $locales
     * @param string|null $directory null writes the language files in place.
     */
    protected function writeExport(array $namespaces, array $locales, bool $overwrite, ?string $directory): ExportResult
    {
        $query = Translation::query()
            ->toBase()
            ->select(['locale', 'namespace', 'group', 'key', 'value'])
            ->orderBy('namespace')
            ->orderBy('group')
            ->orderBy('locale')
            ->orderBy('id');

        if ($namespaces !== []) {
            $query->whereIn('namespace', $namespaces);
        }

        if ($locales !== []) {
            $query->whereIn('locale', $locales);
        }

        /** @var array<string, array<string, array<string, array<string, string>>>> $grouped */
        $grouped = [];

        foreach ($query->cursor() as $row) {
            $grouped[(string) $row->namespace][(string) $row->group][(string) $row->locale][(string) $row->key] = (string) $row->value;
        }

        $hints = $this->loader->namespaces();
        $files = [];
        $lineCount = 0;
        $skipped = [];

        foreach ($grouped as $namespace => $byGroup) {
            $basePath = $namespace === Translation::DEFAULT_NAMESPACE
                ? $this->exportPath()
                : ($hints[$namespace] ?? null);

            if (!is_string($basePath) || !TranslationPath::isValidNamespace($namespace)) {
                $skipped[] = "{$namespace}: no lang folder registered (call loadTranslationsFrom() for it)";

                continue;
            }

            foreach ($byGroup as $group => $byLocale) {
                foreach ($byLocale as $locale => $lines) {
                    if (!TranslationPath::isValidLocale($locale) || !TranslationPath::isValidGroup($group, $namespace)) {
                        $skipped[] = "{$namespace}::{$group} ({$locale}): unsafe locale or group name";

                        continue;
                    }

                    $isJson = $group === Translation::JSON_GROUP;
                    $path = $isJson
                        ? "{$basePath}/{$locale}.json"
                        : "{$basePath}/{$locale}/{$group}.php";

                    $existing = $this->readLangFile($path, $isJson);
                    $path = $directory === null ? $path : $this->mirrorPath($directory, $path, $namespace);
                    $incoming = $isJson ? $lines : Arr::undot($lines);

                    if ($isJson) {
                        $merged = $overwrite ? array_replace($existing, $incoming) : array_replace($incoming, $existing);
                    } else {
                        $merged = $overwrite ? array_replace_recursive($existing, $incoming) : array_replace_recursive($incoming, $existing);
                    }

                    $this->files->ensureDirectoryExists(dirname($path));
                    // replace() writes a temporary file and renames it: never a half-written file.
                    $this->files->replace($path, $isJson ? $this->jsonContents($merged) : $this->phpContents($merged));

                    $files[] = $path;
                    $lineCount += count($lines);
                }
            }
        }

        if ($directory === null) {
            $this->cache->resetTranslator();
        }

        return new ExportResult($files, $lineCount, $skipped);
    }

    /**
     * Where a language file goes inside $directory: its path relative to the
     * project (lang/vi/messages.php, app/Modules/Blog/lang/vi/post.php), so
     * the directory can be copied over the project as it is.
     */
    protected function mirrorPath(string $directory, string $path, string $namespace): string
    {
        // loadTranslationsFrom(__DIR__.'/../lang') registers ".../Providers/../lang".
        $path = $this->normalizePath($path);
        $base = rtrim($this->normalizePath(base_path()), '/') . '/';

        if (str_starts_with($path, $base)) {
            return $directory . '/' . substr($path, strlen($base));
        }

        $root = $namespace === Translation::DEFAULT_NAMESPACE ? 'lang' : 'vendor-lang/' . $namespace;
        $parts = explode('/', $path);
        $tail = str_ends_with($path, '.json')
            ? end($parts)
            : implode('/', array_slice($parts, -2));

        return $directory . '/' . $root . '/' . $tail;
    }

    public function flushCache(): void
    {
        $this->cache->flush();
        $this->cache->resetTranslator();
    }

    protected function exportPath(): string
    {
        $path = $this->config->get('modules-language.export_path');

        return is_string($path) && $path !== '' ? $path : lang_path();
    }

    /**
     * Resolve "." and ".." without touching the disk (the file may not exist yet).
     */
    protected function normalizePath(string $path): string
    {
        $parts = [];

        foreach (explode('/', str_replace('\\', '/', $path)) as $part) {
            if ($part === '..' && $parts !== [] && end($parts) !== '..' && end($parts) !== '') {
                array_pop($parts);
            } elseif ($part !== '.' && ($part !== '' || $parts === [])) {
                $parts[] = $part;
            }
        }

        return implode('/', $parts);
    }

    /**
     * @return array<array-key, mixed>
     */
    protected function readLangFile(string $path, bool $isJson): array
    {
        if (!$this->files->exists($path)) {
            return [];
        }

        $lines = $isJson
            ? json_decode($this->files->get($path), true)
            : $this->files->getRequire($path);

        if (!is_array($lines)) {
            // Never overwrite a file we could not read: its lines would be lost.
            throw new RuntimeException("Cannot export into [{$path}]: it does not contain a translation array.");
        }

        return $lines;
    }

    /**
     * @param array<array-key, mixed> $lines
     */
    protected function jsonContents(array $lines): string
    {
        return json_encode($lines, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . "\n";
    }

    /**
     * @param array<array-key, mixed> $lines
     */
    protected function phpContents(array $lines): string
    {
        return "<?php\n\nreturn " . $this->exportArray($lines, 0) . ";\n";
    }

    /**
     * var_export() with short arrays and 4-space indentation.
     *
     * @param array<array-key, mixed> $array
     */
    protected function exportArray(array $array, int $depth): string
    {
        if ($array === []) {
            return '[]';
        }

        $indent = str_repeat('    ', $depth + 1);
        $output = "[\n";

        foreach ($array as $key => $value) {
            $output .= $indent . var_export($key, true) . ' => '
                . (is_array($value) ? $this->exportArray($value, $depth + 1) : var_export($value, true))
                . ",\n";
        }

        return $output . str_repeat('    ', $depth) . ']';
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
