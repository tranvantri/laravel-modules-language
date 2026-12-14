<?php

namespace Nwidart\Modules\Language\Tests\Feature;

use Nwidart\Modules\Language\Models\Translation;
use Nwidart\Modules\Language\Tests\TestCase;

class TranslationManagerTest extends TestCase
{
    public function test_import_copies_every_file_line(): void
    {
        $written = $this->manager()->import();

        $this->assertGreaterThan(0, $written);
        $this->assertDatabaseHas('language_translations', ['locale' => 'vi', 'namespace' => '*', 'group' => 'messages', 'key' => 'welcome', 'value' => 'Xin chào']);
        $this->assertDatabaseHas('language_translations', ['locale' => 'vi', 'namespace' => '*', 'group' => 'messages', 'key' => 'nested.title']);
        $this->assertDatabaseHas('language_translations', ['locale' => 'en', 'namespace' => '*', 'group' => 'admin/users', 'key' => 'title']);
        $this->assertDatabaseHas('language_translations', ['locale' => 'vi', 'namespace' => '*', 'group' => '*', 'key' => 'Save changes.', 'value' => 'Lưu thay đổi.']);
        $this->assertDatabaseHas('language_translations', ['locale' => 'vi', 'namespace' => 'blog', 'group' => 'post', 'key' => 'title']);
        $this->assertDatabaseHas('language_translations', ['locale' => 'en', 'namespace' => '*', 'group' => 'validation', 'key' => 'required']);
    }

    public function test_import_overwrites_duplicate_keys_by_default(): void
    {
        $manager = $this->manager();
        $manager->put('vi', 'messages', 'welcome', 'Admin sửa');
        $manager->put('vi', 'messages', 'db_only', 'Chỉ có trong DB');

        $manager->import();
        $this->nextRequest();

        $this->assertSame('Xin chào', __('messages.welcome', [], 'vi'));
        $this->assertSame('Chỉ có trong DB', $manager->overrides('vi', 'messages')['db_only']);
    }

    public function test_import_can_keep_existing_database_lines(): void
    {
        $manager = $this->manager();
        $manager->put('vi', 'messages', 'welcome', 'Admin sửa');

        $manager->import([], [], false);

        $this->assertSame('Admin sửa', $manager->overrides('vi', 'messages')['welcome']);
        $this->assertSame('Tiêu đề lồng', $manager->overrides('vi', 'messages')['nested.title']);
    }

    public function test_import_locale_filter(): void
    {
        $this->manager()->import([], ['vi']);

        $this->assertSame(['vi'], Translation::query()->distinct()->pluck('locale')->all());
    }

    public function test_import_filter_only_touches_the_given_namespaces(): void
    {
        $this->manager()->import(['blog']);

        $this->assertSame(['blog'], Translation::query()->distinct()->pluck('namespace')->all());
    }

    public function test_import_writes_in_chunks(): void
    {
        config(['modules-language.import_chunk_size' => 3]);

        $written = $this->manager()->import();

        $this->assertSame(Translation::query()->count(), $written);
        $this->assertGreaterThan(3, $written);
    }

    public function test_import_command(): void
    {
        $this->manager()->put('vi', 'messages', 'welcome', 'Admin sửa');

        $this->artisan('modules:language-file-to-database', ['--filters' => ['*'], '--keep-existing' => true])->assertSuccessful();
        $this->assertSame('Admin sửa', $this->manager()->overrides('vi', 'messages')['welcome']);
        $this->assertDatabaseMissing('language_translations', ['namespace' => 'blog']);

        $this->artisan('modules:language-file-to-database', ['--locales' => ['vi']])->assertSuccessful();
        $this->assertSame('Xin chào', $this->manager()->overrides('vi', 'messages')['welcome']);
        $this->assertDatabaseHas('language_translations', ['namespace' => 'blog', 'locale' => 'vi']);
        $this->assertDatabaseMissing('language_translations', ['namespace' => 'blog', 'locale' => 'en']);
    }

    public function test_lines_merge_files_and_database(): void
    {
        $manager = $this->manager();
        $manager->put('vi', 'messages', 'welcome', 'Chào mừng');
        $manager->put('vi', 'messages', 'extra', 'Thêm');

        $this->assertSame([
            'welcome' => 'Chào mừng',
            'nested.title' => 'Tiêu đề lồng',
            'extra' => 'Thêm',
        ], $manager->lines('vi', 'messages'));
        $this->assertSame(['extra' => 'Thêm', 'welcome' => 'Chào mừng'], $this->sorted($manager->overrides('vi', 'messages')));
    }

    public function test_groups_and_locales_are_discovered(): void
    {
        $manager = $this->manager();
        $manager->put('ja', 'dashboard', 'title', 'ダッシュボード', 'shop');

        $groups = $manager->groups();

        $this->assertContains('messages', $groups['*']);
        $this->assertContains('admin/users', $groups['*']);
        $this->assertContains('*', $groups['*']);
        $this->assertContains('validation', $groups['*']);
        $this->assertSame(['post'], $groups['blog']);
        $this->assertSame(['dashboard'], $groups['shop']);
        $this->assertSame(['en', 'ja', 'vi'], $manager->locales());
    }

    public function test_missing_lists_untranslated_keys(): void
    {
        $missing = $this->manager()->missing('vi', 'en', ['*', 'blog']);

        $this->assertSame(['only_en'], $missing['*']['messages']);
        $this->assertSame(['title'], $missing['*']['admin/users']);
        $this->assertArrayNotHasKey('blog', $missing);
        $this->assertArrayNotHasKey('*', $missing['*']);

        $this->manager()->put('vi', 'messages', 'only_en', 'Đã dịch');

        $this->assertArrayNotHasKey('messages', $this->manager()->missing('vi', 'en', ['*'])['*']);
    }

    /**
     * @param array<string, string> $lines
     * @return array<string, string>
     */
    private function sorted(array $lines): array
    {
        ksort($lines);

        return $lines;
    }
}
