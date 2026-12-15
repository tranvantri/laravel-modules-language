<?php

namespace Nwidart\Modules\Language\Tests\Feature;

use Illuminate\Filesystem\Filesystem;
use InvalidArgumentException;
use Nwidart\Modules\Language\Models\Translation;
use Nwidart\Modules\Language\Tests\TestCase;
use RuntimeException;

class TranslationExportTest extends TestCase
{
    private ?string $workspace = null;

    /**
     * Export writes files: work on a throw-away copy of the fixtures.
     */
    protected function fixturesPath(): string
    {
        if ($this->workspace === null) {
            $this->workspace = sys_get_temp_dir() . '/modules-language-' . bin2hex(random_bytes(6));
            (new Filesystem())->copyDirectory(__DIR__ . '/../fixtures', $this->workspace);
        }

        return $this->workspace;
    }

    protected function tearDown(): void
    {
        if ($this->workspace !== null) {
            (new Filesystem())->deleteDirectory($this->workspace);
        }

        parent::tearDown();
    }

    /**
     * @return array<array-key, mixed>
     */
    private function requireFile(string $relative): array
    {
        $path = $this->fixturesPath() . '/' . $relative;
        $this->assertFileExists($path);

        return require $path;
    }

    public function test_exports_app_group_and_merges_with_the_existing_file(): void
    {
        $manager = $this->manager();
        $manager->put('vi', 'messages', 'welcome', 'Chào mừng');        // exists in file: database wins
        $manager->put('vi', 'messages', 'nested.subtitle', 'Phụ đề');   // new nested key
        $manager->put('vi', 'messages', 'it\'s', 'Có "nháy"');          // quotes are escaped

        $result = $manager->export();

        $this->assertSame([
            'welcome' => 'Chào mừng',
            'nested' => ['title' => 'Tiêu đề lồng', 'subtitle' => 'Phụ đề'],
            'it\'s' => 'Có "nháy"',
        ], $this->requireFile('lang/vi/messages.php'));
        $this->assertContains($this->fixturesPath() . '/lang/vi/messages.php', $result->files);
        $this->assertSame(3, $result->lines);
        $this->assertSame([], $result->skipped);
    }

    public function test_keep_existing_leaves_file_values(): void
    {
        $manager = $this->manager();
        $manager->put('vi', 'messages', 'welcome', 'Chào mừng');
        $manager->put('vi', 'messages', 'new_key', 'Mới');

        $manager->export([], [], false);

        $lines = $this->requireFile('lang/vi/messages.php');
        $this->assertSame('Xin chào', $lines['welcome']);
        $this->assertSame('Mới', $lines['new_key']);
    }

    public function test_exports_new_locale_nested_group_and_json(): void
    {
        $manager = $this->manager();
        $manager->put('ja', 'admin/users', 'title', 'ユーザー');
        $manager->putJson('vi', 'Save changes.', 'Lưu lại.');
        $manager->putJson('vi', 'New sentence.', 'Câu mới.');

        $manager->export();

        $this->assertSame(['title' => 'ユーザー'], $this->requireFile('lang/ja/admin/users.php'));

        $json = (string) file_get_contents($this->fixturesPath() . '/lang/vi.json');
        $this->assertSame(['Save changes.' => 'Lưu lại.', 'New sentence.' => 'Câu mới.'], json_decode($json, true));
        $this->assertStringContainsString('Câu mới', $json, 'Unicode is written unescaped');
    }

    public function test_module_lines_go_to_the_module_lang_folder(): void
    {
        $this->manager()->put('vi', 'post', 'title', 'Bài viết', 'blog');
        $this->manager()->put('vi', 'post', 'body', 'Nội dung', 'blog');

        $this->manager()->export();

        $this->assertSame(
            ['title' => 'Bài viết', 'body' => 'Nội dung'],
            $this->requireFile('modules/blog/lang/vi/post.php'),
        );
        $this->assertFileDoesNotExist($this->fixturesPath() . '/lang/vi/post.php');
    }

    public function test_namespace_without_lang_folder_is_skipped(): void
    {
        $this->manager()->put('vi', 'dashboard', 'title', 'Bảng điều khiển', 'shop');

        $result = $this->manager()->export();

        $this->assertSame([], $result->files);
        $this->assertCount(1, $result->skipped);
        $this->assertStringStartsWith('shop:', $result->skipped[0]);
    }

    public function test_filters_by_namespace_and_locale(): void
    {
        $manager = $this->manager();
        $manager->put('vi', 'messages', 'welcome', 'Chào mừng');
        $manager->put('en', 'messages', 'welcome', 'Hello there');
        $manager->put('vi', 'post', 'title', 'Bài viết', 'blog');

        $result = $manager->export(['*'], ['vi']);

        $this->assertSame([$this->fixturesPath() . '/lang/vi/messages.php'], $result->files);
        $this->assertSame('Welcome', $this->requireFile('lang/en/messages.php')['welcome']);
        $this->assertSame('Tiêu đề bài viết', $this->requireFile('modules/blog/lang/vi/post.php')['title']);
    }

    public function test_round_trip_export_then_import_gives_the_same_translations(): void
    {
        $manager = $this->manager();
        $manager->put('vi', 'messages', 'welcome', 'Chào mừng');
        $manager->put('vi', 'post', 'title', 'Bài viết', 'blog');

        $manager->export();
        Translation::query()->delete();
        $this->nextRequest();

        // Database empty: the files alone now give the exported lines.
        $this->assertSame('Chào mừng', __('messages.welcome', [], 'vi'));
        $this->assertSame('Bài viết', __('blog::post.title', [], 'vi'));

        $manager->import();
        $this->assertSame('Chào mừng', $manager->overrides('vi', 'messages')['welcome']);
    }

    public function test_unsafe_names_are_rejected_and_never_written(): void
    {
        try {
            $this->manager()->put('vi', '../../evil', 'key', 'value');
            $this->fail('Unsafe group accepted');
        } catch (InvalidArgumentException) {
            // expected
        }

        // Rows written around the manager are skipped on export.
        Translation::query()->insert([
            ['locale' => '../vi', 'namespace' => '*', 'group' => 'messages', 'key' => 'a', 'value' => 'x'],
            ['locale' => 'vi', 'namespace' => '*', 'group' => '../../evil', 'key' => 'a', 'value' => 'x'],
        ]);

        $result = $this->manager()->export();

        $this->assertSame([], $result->files);
        $this->assertCount(2, $result->skipped);
        // Where the two rows would land without the check (lang/vi/../../evil.php, lang/../vi/messages.php).
        $this->assertFileDoesNotExist($this->fixturesPath() . '/evil.php');
        $this->assertDirectoryDoesNotExist($this->fixturesPath() . '/vi');
    }

    public function test_unreadable_target_file_is_not_overwritten(): void
    {
        $path = $this->fixturesPath() . '/lang/vi/broken.php';
        file_put_contents($path, "<?php\n\nreturn 'not an array';\n");
        $this->manager()->put('vi', 'broken', 'key', 'value');

        try {
            $this->manager()->export();
            $this->fail('Broken file overwritten');
        } catch (RuntimeException) {
            $this->assertSame("<?php\n\nreturn 'not an array';\n", file_get_contents($path));
        }
    }

    public function test_export_command(): void
    {
        $this->manager()->put('vi', 'messages', 'welcome', 'Chào mừng');
        $this->manager()->put('vi', 'dashboard', 'title', 'Bảng', 'shop');

        $this->artisan('modules:language-database-to-file', ['--locales' => ['vi']])
            ->expectsOutputToContain('Skipped shop')
            ->assertSuccessful();

        $this->assertSame('Chào mừng', $this->requireFile('lang/vi/messages.php')['welcome']);

        $this->manager()->put('vi', 'messages', 'welcome', 'Lần hai');
        $this->artisan('modules:language-database-to-file', ['--keep-existing' => true])->assertSuccessful();

        $this->assertSame('Chào mừng', $this->requireFile('lang/vi/messages.php')['welcome']);
    }

    public function test_export_to_a_directory_leaves_the_language_files_alone(): void
    {
        $manager = $this->manager();
        $manager->put('vi', 'messages', 'welcome', 'Chào mừng');
        $manager->put('vi', 'post', 'title', 'Bài viết mới', 'blog');
        $manager->putJson('vi', 'Save', 'Lưu');
        $before = file_get_contents($this->fixturesPath() . '/lang/vi/messages.php');
        $target = $this->fixturesPath() . '/download';

        $result = $manager->exportTo($target);

        // The fixtures are outside the Laravel base path, so they go under lang/ and vendor-lang/{namespace}/.
        $this->assertSame(['welcome' => 'Chào mừng', 'nested' => ['title' => 'Tiêu đề lồng']], require $target . '/lang/vi/messages.php');
        $this->assertSame('Bài viết mới', (require $target . '/vendor-lang/blog/vi/post.php')['title']);
        $this->assertSame('Lưu', json_decode((string) file_get_contents($target . '/lang/vi.json'), true)['Save']);
        $this->assertSame(3, $result->lines);
        $this->assertCount(3, $result->files);
        $this->assertSame($before, file_get_contents($this->fixturesPath() . '/lang/vi/messages.php'));
        $this->assertSame('Tiêu đề bài viết', (require $this->fixturesPath() . '/modules/blog/lang/vi/post.php')['title']);
    }

    public function test_export_to_keeps_project_relative_paths_inside_the_base_path(): void
    {
        $langPath = base_path('lang-export-test');
        (new Filesystem())->copyDirectory($this->fixturesPath() . '/lang', $langPath);
        $this->app['config']->set('modules-language.export_path', $langPath);
        // Registered the usual way from a provider: loadTranslationsFrom(__DIR__.'/../lang', 'shop').
        $this->app['translator']->addNamespace('shop', base_path('lang-export-test/Providers/../shop-lang'));
        $this->manager()->put('vi', 'messages', 'welcome', 'Chào mừng');
        $this->manager()->put('vi', 'cart', 'title', 'Giỏ hàng', 'shop');
        $target = $this->fixturesPath() . '/download';

        try {
            $result = $this->manager()->exportTo($target, [], ['vi']);
        } finally {
            (new Filesystem())->deleteDirectory($langPath);
        }

        $this->assertSame('Chào mừng', (require $target . '/lang-export-test/vi/messages.php')['welcome']);
        $this->assertSame(['title' => 'Giỏ hàng'], require $target . '/lang-export-test/shop-lang/vi/cart.php');
        $this->assertSame([], array_filter($result->files, fn (string $file) => str_contains($file, '..')));
    }
}
