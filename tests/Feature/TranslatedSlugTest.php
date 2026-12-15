<?php

namespace Nwidart\Modules\Language\Tests\Feature;

use Nwidart\Modules\Language\Tests\Models\Article;
use Nwidart\Modules\Language\Tests\TestCase;

class TranslatedSlugTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->seedLanguages();
    }

    /**
     * @param array<string, array<string, string|null>> $translations
     */
    private function create(array $translations): Article
    {
        $article = new Article();
        $article->fillTranslations($translations)->save();

        return $article;
    }

    public function test_slug_is_made_from_the_title_per_locale(): void
    {
        $article = $this->create([
            'en' => ['title' => 'Hello World!'],
            'vi' => ['title' => 'Xin chào thế giới'],
            'ja' => ['title' => 'こんにちは 世界'],
        ]);

        $this->assertSame('hello-world', $article->translate('slug', 'en', false));
        $this->assertSame('xin-chao-the-gioi', $article->translate('slug', 'vi', false));
        $this->assertSame('こんにちは-世界', $article->translate('slug', 'ja', false));
    }

    public function test_slugs_are_unique_per_locale(): void
    {
        $first = $this->create(['en' => ['title' => 'Same'], 'vi' => ['title' => 'Same']]);
        $second = $this->create(['en' => ['title' => 'Same']]);
        $third = $this->create(['en' => ['title' => 'Same']]);

        $this->assertSame('same', $first->translate('slug', 'en', false));
        $this->assertSame('same', $first->translate('slug', 'vi', false));
        $this->assertSame('same-2', $second->translate('slug', 'en', false));
        $this->assertSame('same-3', $third->translate('slug', 'en', false));
    }

    public function test_given_slug_is_normalised_and_kept_when_the_title_changes(): void
    {
        $article = $this->create(['en' => ['title' => 'Title', 'slug' => 'My Custom Slug']]);
        $this->assertSame('my-custom-slug', $article->translate('slug', 'en', false));

        $article->setTranslation('title', 'en', 'New title')->save();
        $this->assertSame('my-custom-slug', $article->fresh()?->translate('slug', 'en', false));

        $article->setTranslation('slug', 'en', '')->save();
        $this->assertSame('new-title', $article->fresh()?->translate('slug', 'en', false));
    }

    public function test_saving_again_keeps_its_own_slug(): void
    {
        $article = $this->create(['en' => ['title' => 'Same']]);

        $article->setTranslations('en', ['title' => 'Same', 'slug' => 'same'])->save();

        $this->assertSame('same', $article->fresh()?->translate('slug', 'en', false));
    }
}
