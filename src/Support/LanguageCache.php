<?php

namespace Nwidart\Modules\Language\Support;

use Closure;
use Illuminate\Contracts\Cache\Factory as CacheFactory;
use Illuminate\Contracts\Cache\Repository as CacheRepository;
use Illuminate\Contracts\Config\Repository as Config;
use Illuminate\Contracts\Container\Container;
use Illuminate\Translation\Translator;

/**
 * Cache for database translations and languages.
 *
 * Every key carries a version number. flush() bumps the version, which drops
 * every entry at once on any cache store (no tags needed); old entries expire
 * through the configured ttl.
 */
class LanguageCache
{
    /**
     * Languages of the current process, so repeated lookups in one request
     * (fallback locales, validation rules, views) do not hit the cache store.
     */
    protected mixed $languages = null;

    protected bool $languagesLoaded = false;

    public function __construct(
        protected CacheFactory $cache,
        protected Config $config,
        protected Container $container,
    ) {
    }

    public function enabled(): bool
    {
        $setting = $this->config->get('modules-language.cache');

        // Published configs from older versions used a plain boolean.
        if (is_array($setting)) {
            return (bool) ($setting['enabled'] ?? true);
        }

        return (bool) $setting;
    }

    /**
     * @template T
     * @param Closure(): T $callback
     * @return T
     */
    public function rememberGroup(string $locale, string $namespace, string $group, Closure $callback): mixed
    {
        return $this->remember($this->groupKey($locale, $namespace, $group), $callback);
    }

    public function forgetGroup(string $locale, string $namespace, string $group): void
    {
        if ($this->enabled()) {
            $this->store()->forget($this->groupKey($locale, $namespace, $group));
        }
    }

    /**
     * The cache store keeps plain arrays only: Laravel 13 refuses to unserialize
     * objects unless cache.serializable_classes allows them. $hydrate turns the
     * rows into objects once per request or job.
     *
     * @template T
     * @param Closure(): array<int, array<string, mixed>> $load
     * @param Closure(array<int, array<string, mixed>>): T $hydrate
     * @return T
     */
    public function rememberLanguages(Closure $load, Closure $hydrate): mixed
    {
        if (!$this->languagesLoaded) {
            $this->languages = $hydrate($this->remember($this->key('languages'), $load));
            $this->languagesLoaded = true;
        }

        return $this->languages;
    }

    public function forgetLanguages(): void
    {
        $this->forgetLoadedLanguages();

        if ($this->enabled()) {
            $this->store()->forget($this->key('languages'));
        }
    }

    /**
     * Drop every cached translation and language list.
     */
    public function flush(): void
    {
        $this->forgetLoadedLanguages();

        $store = $this->store();
        $versionKey = $this->prefix() . ':version';

        $store->forever($versionKey, (int) $store->get($versionKey, 1) + 1);
    }

    public function forgetLoadedLanguages(): void
    {
        $this->languages = null;
        $this->languagesLoaded = false;
    }

    /**
     * Make the translator of the current request load groups again.
     */
    public function resetTranslator(): void
    {
        if (!$this->container->resolved('translator')) {
            return;
        }

        $translator = $this->container->make('translator');

        if ($translator instanceof Translator) {
            $translator->setLoaded([]);
        }
    }

    /**
     * @template T
     * @param Closure(): T $callback
     * @return T
     */
    protected function remember(string $key, Closure $callback): mixed
    {
        if (!$this->enabled()) {
            return $callback();
        }

        $ttl = $this->config->get('modules-language.cache.ttl');

        return $ttl === null
            ? $this->store()->rememberForever($key, $callback)
            : $this->store()->remember($key, (int) $ttl, $callback);
    }

    protected function groupKey(string $locale, string $namespace, string $group): string
    {
        return $this->key('lines', $locale, $namespace, $group);
    }

    protected function key(string ...$parts): string
    {
        $version = (int) $this->store()->get($this->prefix() . ':version', 1);

        return implode(':', [$this->prefix(), 'v' . $version, ...$parts]);
    }

    protected function prefix(): string
    {
        $prefix = $this->config->get('modules-language.cache.prefix');

        return is_string($prefix) && $prefix !== '' ? $prefix : 'modules-language';
    }

    protected function store(): CacheRepository
    {
        $store = $this->config->get('modules-language.cache.store');

        return $this->cache->store(is_string($store) && $store !== '' ? $store : null);
    }
}
