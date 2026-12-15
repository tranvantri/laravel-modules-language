<?php

namespace Nwidart\Modules\Language\Tests\Feature;

use InvalidArgumentException;
use Nwidart\Modules\Language\Models\Language;
use Nwidart\Modules\Language\Models\ModelTranslation;
use Nwidart\Modules\Language\Tests\Models\Article;
use Nwidart\Modules\Language\Tests\Models\Page;
use Nwidart\Modules\Language\Tests\TestCase;

class ModelTranslationTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->seedLanguages();
    }

    private function article(): Article
    {
        $article = new Article(['status' => 'published']);
        $article->fillTranslations([
            'en' => ['title' => 'Hello world', 'body' => 'English body'],
            'vi' => ['title' => 'Xin chào', 'body' => 'Nội dung'],
        ]);
        $article->save();

        return $article;
    }

    public function test_fields_are_saved_and_read_per_locale(): void
    {
        $article = Article::query()->findOrFail($this->article()->id);

        $this->assertSame('Hello world', $article->translate('title', 'en'));
        $this->assertSame('Xin chào', $article->translate('title', 'vi'));
        $this->assertSame(['en', 'vi'], $article->translatedLocales());
        $this->assertSame(['title' => 'Xin chào', 'slug' => 'xin-chao', 'body' => 'Nội dung'], $article->getTranslations('vi'));
        $this->assertDatabaseCount('language_model_translations', 6);
    }

    public function test_attribute_access_uses_the_current_locale(): void
    {
        $article = Article::query()->findOrFail($this->article()->id);

        $this->app->setLocale('vi');
        $this->assertSame('Xin chào', $article->title);
        $this->assertSame('Xin chào', $article->toArray()['title']);

        $article->title = 'Chào thế giới';
        $article->save();

        $this->assertSame('Chào thế giới', $article->fresh()?->translate('title', 'vi'));
        $this->assertSame('Hello world', $article->fresh()?->translate('title', 'en'));
    }

    public function test_missing_locale_falls_back_to_the_default_language(): void
    {
        $article = $this->article();
        Language::query()->where('language_code', 'vi')->update(['is_default' => false]);

        $this->assertSame('Hello world', $article->translate('title', 'ja'));
        $this->assertNull($article->translate('title', 'ja', false));
        $this->assertSame('en', $article->translatedLocaleFor('title', 'ja'));
        $this->assertSame('vi', $article->translatedLocaleFor('title', 'vi'));
    }

    public function test_display_locale_keeps_every_field_in_one_language(): void
    {
        $article = new Article();
        $article->setTranslations('en', ['title' => 'Hello', 'body' => 'English body'])
            ->setTranslations('vi', ['title' => 'Xin chào'])
            ->save();

        $this->assertSame('vi', $article->displayLocale('vi'));
        $this->assertNull($article->translate('body', $article->displayLocale('vi'), false));
        $this->assertSame('en', $article->displayLocale('ja'));
        $this->assertNull((new Article())->displayLocale('vi'));
    }

    public function test_fallback_follows_the_default_language_when_it_changes(): void
    {
        $article = new Article();
        $article->setTranslations('vi', ['title' => 'Chỉ tiếng Việt'])->save();

        $this->assertNull($article->translate('title', 'ja'));

        Language::query()->where('language_code', 'vi')->firstOrFail()->update(['is_default' => true]);

        $this->assertSame('Chỉ tiếng Việt', $article->translate('title', 'ja'));
    }

    public function test_empty_value_and_forget_locale_delete_rows(): void
    {
        $article = $this->article();

        $article->setTranslation('body', 'vi', '')->save();
        $this->assertNull($article->translate('body', 'vi', false));
        $this->assertDatabaseMissing('language_model_translations', ['locale' => 'vi', 'field' => 'body']);

        $article->forgetLocale('vi')->save();
        $this->assertSame(['en'], $article->fresh()?->translatedLocales());
        $this->assertSame(['vi', 'ja'], $article->fresh()?->missingLocales());
    }

    public function test_translation_only_change_touches_updated_at(): void
    {
        $article = $this->article();
        $before = $article->updated_at;

        $this->travel(5)->minutes();
        $article->setTranslation('title', 'ja', 'こんにちは')->save();

        $this->assertTrue($article->fresh()?->updated_at?->gt($before));
    }

    public function test_deleting_the_model_deletes_its_translations(): void
    {
        $article = $this->article();
        $other = $this->article();

        $article->delete();

        $this->assertSame(0, ModelTranslation::query()->where('translatable_id', (string) $article->id)->count());
        $this->assertSame(6, ModelTranslation::query()->where('translatable_id', (string) $other->id)->count());
    }

    public function test_where_translation_finds_by_value_in_a_locale(): void
    {
        $article = $this->article();
        $this->article();

        $this->assertSame([$article->id], Article::query()->whereTranslation('slug', 'xin-chao', 'vi')->pluck('id')->all());
        $this->assertSame([], Article::query()->whereTranslation('slug', 'xin-chao', 'en')->pluck('id')->all());
        $this->assertCount(1, Article::query()->whereTranslation('slug', 'hello-world')->get());
    }

    public function test_order_by_translation_uses_the_default_language_when_missing(): void
    {
        $banana = new Article();
        $banana->setTranslations('en', ['title' => 'Banana'])->setTranslations('vi', ['title' => 'Chuối'])->save();
        $apple = new Article();
        $apple->setTranslations('en', ['title' => 'Apple'])->save();
        $cherry = new Article();
        $cherry->setTranslations('en', ['title' => 'Cherry'])->setTranslations('vi', ['title' => 'Anh đào'])->save();

        $this->assertSame([$apple->id, $banana->id, $cherry->id], Article::query()->orderByTranslation('title', 'en')->pluck('id')->all());
        // vi: "Anh đào", "Apple" (fallback en), "Chuối".
        $this->assertSame([$cherry->id, $apple->id, $banana->id], Article::query()->orderByTranslation('title', 'vi')->pluck('id')->all());
    }

    public function test_eager_loading_avoids_one_query_per_model(): void
    {
        foreach (range(1, 5) as $ignored) {
            $this->article();
        }
        $this->app->make(\Nwidart\Modules\Language\Contracts\LanguageRepositoryInterface::class)->all();

        $queries = $this->countQueries(function (): void {
            foreach (Article::query()->with('translations')->get() as $article) {
                $article->title;
                $article->missingLocales();
            }
        });
        $this->assertSame(2, $queries);

        $this->app->setLocale('vi');
        $articles = Article::query()->withTranslations()->get();
        $this->assertSame(['en', 'vi'], $articles->first()?->translations->pluck('locale')->unique()->sort()->values()->all());
        $this->assertSame('Xin chào', $articles->first()?->title);
    }

    public function test_uuid_models_and_other_models_do_not_mix(): void
    {
        $article = $this->article();
        $page = new Page();
        $page->setTranslation('title', 'en', 'About')->save();

        $this->assertSame('About', Page::query()->with('translations')->findOrFail($page->id)->translate('title', 'en'));
        $this->assertSame('Hello world', Article::query()->findOrFail($article->id)->translate('title', 'en'));
        $this->assertSame(1, $page->translations()->count());
        $this->assertSame(6, $article->translations()->count());
    }

    public function test_invalid_field_or_locale_is_rejected(): void
    {
        $article = new Article();

        $this->expectException(InvalidArgumentException::class);
        $article->setTranslation('status', 'en', 'x');
    }

    public function test_unsafe_locale_is_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        (new Article())->setTranslation('title', '../en', 'x');
    }
}
