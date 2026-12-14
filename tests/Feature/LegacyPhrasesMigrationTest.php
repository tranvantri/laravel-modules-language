<?php

namespace Nwidart\Modules\Language\Tests\Feature;

use Illuminate\Support\Facades\DB;
use Nwidart\Modules\Language\Tests\TestCase;

class LegacyPhrasesMigrationTest extends TestCase
{
    public function test_old_phrases_are_copied_one_row_per_locale(): void
    {
        DB::table('phrases')->insert([
            ['group' => '*', 'key' => 'messages.welcome', 'text' => json_encode(['en' => 'Hi', 'vi' => 'Chào'])],
            ['group' => '*', 'key' => 'messages.nested.title', 'text' => json_encode(['vi' => 'Lồng'])],
            ['group' => 'blog', 'key' => 'blog.post.title', 'text' => json_encode(['vi' => 'Bài'])],
        ]);

        $migration = require __DIR__ . '/../../database/migrations/2026_12_14_000000_create_language_translations_table.php';
        $migration->up();

        $this->assertDatabaseHas('language_translations', ['locale' => 'en', 'namespace' => '*', 'group' => 'messages', 'key' => 'welcome', 'value' => 'Hi']);
        $this->assertDatabaseHas('language_translations', ['locale' => 'vi', 'namespace' => '*', 'group' => 'messages', 'key' => 'welcome', 'value' => 'Chào']);
        $this->assertDatabaseHas('language_translations', ['locale' => 'vi', 'namespace' => '*', 'group' => 'messages', 'key' => 'nested.title', 'value' => 'Lồng']);
        $this->assertDatabaseHas('language_translations', ['locale' => 'vi', 'namespace' => 'blog', 'group' => 'post', 'key' => 'title', 'value' => 'Bài']);
        $this->assertDatabaseCount('language_translations', 4);

        $this->nextRequest();
        $this->assertSame('Bài', __('blog::post.title', [], 'vi'));
    }
}
