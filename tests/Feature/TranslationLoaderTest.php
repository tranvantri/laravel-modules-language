<?php

namespace Nwidart\Modules\Language\Tests\Feature;

use Nwidart\Modules\Language\Services\DatabaseTranslationLoader;
use Nwidart\Modules\Language\Tests\TestCase;

class TranslationLoaderTest extends TestCase
{
    public function test_the_loader_wraps_laravels_file_loader(): void
    {
        $this->assertInstanceOf(DatabaseTranslationLoader::class, $this->app['translator']->getLoader());
    }

    public function test_file_lines_work_without_any_database_rows(): void
    {
        $this->assertSame('Xin chào', __('messages.welcome', [], 'vi'));
        $this->assertSame('Tiêu đề lồng', __('messages.nested.title', [], 'vi'));
        $this->assertSame('Users', __('admin/users.title'));
        $this->assertSame('Lưu thay đổi.', __('Save changes.', [], 'vi'));
        $this->assertSame('Tiêu đề bài viết', __('blog::post.title', [], 'vi'));
    }

    public function test_laravel_framework_lines_are_still_available(): void
    {
        $this->assertSame('The email field is required.', __('validation.required', ['attribute' => 'email']));
    }

    public function test_falls_back_to_the_fallback_locale(): void
    {
        $this->assertSame('Only in English', __('messages.only_en', [], 'vi'));
    }

    public function test_database_lines_override_file_lines(): void
    {
        $manager = $this->manager();
        $manager->put('vi', 'messages', 'welcome', 'Chào mừng');
        $manager->put('vi', 'messages', 'nested.title', 'Tiêu đề mới');
        $manager->put('vi', 'post', 'title', 'Bài viết', 'blog');
        $manager->putJson('vi', 'Save changes.', 'Lưu lại.');

        $this->nextRequest();

        $this->assertSame('Chào mừng', __('messages.welcome', [], 'vi'));
        $this->assertSame('Tiêu đề mới', __('messages.nested.title', [], 'vi'));
        $this->assertSame('Bài viết', __('blog::post.title', [], 'vi'));
        $this->assertSame('Lưu lại.', __('Save changes.', [], 'vi'));
        $this->assertSame('Welcome', __('messages.welcome', [], 'en'));
    }

    public function test_database_can_add_a_locale_that_has_no_files(): void
    {
        $this->manager()->put('ja', 'messages', 'welcome', 'ようこそ');

        $this->assertSame('ようこそ', __('messages.welcome', [], 'ja'));
        $this->assertSame('Only in English', __('messages.only_en', [], 'ja'));
    }

    public function test_replacements_work_on_database_lines(): void
    {
        $this->manager()->put('vi', 'messages', 'hello', 'Chào :name');

        $this->assertSame('Chào Tri', __('messages.hello', ['name' => 'Tri'], 'vi'));
        $this->assertSame('Chào Tri', __p('messages.hello', ['name' => 'Tri'], 'vi'));
    }

    public function test_change_is_visible_in_the_same_request(): void
    {
        $this->assertSame('Xin chào', __('messages.welcome', [], 'vi'));

        $this->manager()->put('vi', 'messages', 'welcome', 'Chào mừng');

        $this->assertSame('Chào mừng', __('messages.welcome', [], 'vi'));
    }

    public function test_forget_restores_the_file_line(): void
    {
        $manager = $this->manager();
        $manager->put('vi', 'messages', 'welcome', 'Chào mừng');
        $this->nextRequest();
        $this->assertSame('Chào mừng', __('messages.welcome', [], 'vi'));

        $this->assertTrue($manager->forget('vi', 'messages', 'welcome'));
        $this->nextRequest();

        $this->assertSame('Xin chào', __('messages.welcome', [], 'vi'));
        $this->assertFalse($manager->forget('vi', 'messages', 'welcome'));
    }

    public function test_missing_table_falls_back_to_files(): void
    {
        $this->app['db']->connection()->getSchemaBuilder()->drop('language_translations');
        $this->nextRequest();

        $this->assertSame('Xin chào', __('messages.welcome', [], 'vi'));
    }
}
