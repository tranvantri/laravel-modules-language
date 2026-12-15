<?php

namespace Nwidart\Modules\Language\Tests\Feature;

use Illuminate\Support\Facades\DB;
use Nwidart\Modules\Language\Models\Translation;
use Nwidart\Modules\Language\Tests\TestCase;

class TranslationCacheTest extends TestCase
{
    public function test_cached_request_runs_no_translation_queries(): void
    {
        $this->manager()->put('vi', 'messages', 'welcome', 'Chào mừng');

        $this->nextRequest();
        $first = $this->countQueries(fn () => __('messages.welcome', [], 'vi'));

        $this->nextRequest();
        $second = $this->countQueries(fn () => __('messages.welcome', [], 'vi'));

        $this->assertGreaterThan(0, $first);
        $this->assertSame(0, $second);
    }

    public function test_saving_a_translation_clears_only_its_group(): void
    {
        $manager = $this->manager();
        $manager->put('vi', 'messages', 'welcome', 'Một');
        $manager->put('vi', 'post', 'title', 'Bài', 'blog');

        $this->nextRequest();
        __('messages.welcome', [], 'vi');
        __('blog::post.title', [], 'vi');

        $manager->put('vi', 'messages', 'welcome', 'Hai');
        $this->nextRequest();

        $this->assertSame('Hai', __('messages.welcome', [], 'vi'));
        $this->assertSame(0, $this->countQueries(fn () => __('blog::post.title', [], 'vi')));
    }

    public function test_eloquent_updates_clear_the_cache_too(): void
    {
        $this->manager()->put('vi', 'messages', 'welcome', 'Một');
        $this->nextRequest();
        __('messages.welcome', [], 'vi');

        Translation::query()->where('key', 'welcome')->where('locale', 'vi')->firstOrFail()->update(['value' => 'Hai']);
        $this->nextRequest();

        $this->assertSame('Hai', __('messages.welcome', [], 'vi'));
    }

    public function test_moving_a_line_to_another_group_clears_both_groups(): void
    {
        $translation = $this->manager()->put('vi', 'messages', 'welcome', 'Một');
        $this->nextRequest();
        __('messages.welcome', [], 'vi');

        $translation->update(['group' => 'other']);
        $this->nextRequest();

        $this->assertSame('Xin chào', __('messages.welcome', [], 'vi'));
        $this->assertSame('Một', __('other.welcome', [], 'vi'));
    }

    public function test_flush_cache_picks_up_rows_written_without_eloquent(): void
    {
        $this->nextRequest();
        __('messages.welcome', [], 'vi');

        DB::table('language_translations')->insert([
            'locale' => 'vi', 'namespace' => '*', 'group' => 'messages', 'key' => 'welcome', 'value' => 'Từ SQL',
        ]);
        $this->nextRequest();
        $this->assertSame('Xin chào', __('messages.welcome', [], 'vi'));

        $this->artisan('modules:language-cache-clear')->assertSuccessful();
        $this->nextRequest();

        $this->assertSame('Từ SQL', __('messages.welcome', [], 'vi'));
    }

    public function test_cache_can_be_disabled(): void
    {
        config(['modules-language.cache.enabled' => false]);

        $this->nextRequest();
        __('messages.welcome', [], 'vi');
        $this->nextRequest();

        $this->assertGreaterThan(0, $this->countQueries(fn () => __('messages.welcome', [], 'vi')));
    }

    public function test_old_boolean_cache_setting_is_still_understood(): void
    {
        config(['modules-language.cache' => false]);

        $this->nextRequest();
        __('messages.welcome', [], 'vi');
        $this->nextRequest();

        $this->assertGreaterThan(0, $this->countQueries(fn () => __('messages.welcome', [], 'vi')));
    }
}
