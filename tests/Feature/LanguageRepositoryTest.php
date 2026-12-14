<?php

namespace Nwidart\Modules\Language\Tests\Feature;

use Illuminate\Contracts\Queue\Job;
use Illuminate\Queue\Events\JobProcessing;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Mockery;
use Nwidart\Modules\Language\Contracts\LanguageRepositoryInterface;
use Nwidart\Modules\Language\Models\Language;
use Nwidart\Modules\Language\Support\LanguageCache;
use Nwidart\Modules\Language\Tests\TestCase;

class LanguageRepositoryTest extends TestCase
{
    private function repository(): LanguageRepositoryInterface
    {
        return $this->app->make(LanguageRepositoryInterface::class);
    }

    public function test_model_uses_the_migrated_table(): void
    {
        Language::factory()->create();

        $this->assertDatabaseCount('languages', 1);
    }

    public function test_options_active_and_default(): void
    {
        Language::factory()->default()->create(['language_code' => 'vi', 'name' => 'Tiếng Việt']);
        Language::factory()->create(['language_code' => 'en', 'name' => 'English']);
        Language::factory()->inactive()->create(['language_code' => 'ja', 'name' => 'Japanese']);

        $repository = $this->repository();

        $this->assertSame(['en' => 'English', 'ja' => 'Japanese', 'vi' => 'Tiếng Việt'], $repository->getOptions());
        $this->assertSame(['en' => 'English', 'vi' => 'Tiếng Việt'], $repository->getOptions(true));
        $this->assertSame(['ja' => 'Japanese'], $repository->getOptions(false));
        $this->assertSame(['en', 'vi'], $repository->getActiveLanguages()->pluck('language_code')->all());
        $this->assertSame('vi', $repository->getDefaultLanguage()?->language_code);
        $this->assertSame('Japanese', $repository->findByCode('ja')?->name);
        $this->assertNull($repository->findByCode('fr'));
    }

    public function test_only_one_default_language(): void
    {
        $vi = Language::factory()->default()->create(['language_code' => 'vi']);
        $en = Language::factory()->create(['language_code' => 'en']);

        $en->update(['is_default' => true]);

        $this->assertFalse($vi->fresh()->is_default);
        $this->assertSame('en', $this->repository()->getDefaultLanguage()?->language_code);
    }

    public function test_languages_are_cached_and_refreshed_on_change(): void
    {
        Language::factory()->create(['language_code' => 'en', 'name' => 'English']);
        $repository = $this->repository();

        $repository->all();
        $this->assertSame(0, $this->countQueries(fn () => $repository->all()));

        Language::factory()->create(['language_code' => 'vi', 'name' => 'Tiếng Việt']);
        $this->assertCount(2, $repository->all());

        Language::query()->where('language_code', 'vi')->firstOrFail()->delete();
        $this->assertCount(1, $repository->all());
    }

    public function test_languages_are_kept_for_the_request_and_reloaded_for_the_next_job(): void
    {
        Language::factory()->create(['language_code' => 'en', 'name' => 'English']);
        $repository = $this->repository();
        $this->assertCount(1, $repository->all());

        // Another process adds a language and clears the shared cache.
        DB::table('languages')->insert(['language_code' => 'vi', 'name' => 'Tiếng Việt']);
        Cache::flush();

        $this->assertCount(1, $repository->all());

        $job = Mockery::mock(Job::class);
        $job->allows('payload')->andReturn([]);
        event(new JobProcessing('sync', $job));

        $this->assertCount(2, $repository->all());
    }

    public function test_languages_survive_the_cache_store_without_serializable_classes(): void
    {
        Language::factory()->default()->create(['language_code' => 'en', 'name' => 'English']);
        $this->repository()->all();

        // Next request: read from the cache store, not from memory.
        $this->app->make(LanguageCache::class)->forgetLoadedLanguages();
        $languages = $this->countQueries(fn () => $this->repository()->all());

        $this->assertSame(0, $languages);
        $this->assertInstanceOf(Language::class, $this->repository()->all()->first());
        $this->assertSame('en', $this->repository()->getDefaultLanguage()?->language_code);
    }

    public function test_entity_contract(): void
    {
        $language = Language::factory()->create();

        $this->assertSame($language->id, $language->entityId());
        $this->assertSame('language', $language->entityType());
    }
}
