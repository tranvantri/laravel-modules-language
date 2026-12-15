<?php

namespace Nwidart\Modules\Language\Tests\Feature;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Nwidart\Modules\Language\Models\Language;
use Nwidart\Modules\Language\Tests\TestCase;

class DropUnusedLanguageColumnsMigrationTest extends TestCase
{
    private const array COLUMNS = ['charset', 'is_master', 'version', 'store_id'];

    private function migration(): object
    {
        return require __DIR__ . '/../../database/migrations/2026_12_16_000000_drop_unused_language_columns.php';
    }

    public function test_fresh_installs_never_have_the_columns(): void
    {
        foreach (self::COLUMNS as $column) {
            $this->assertFalse(Schema::hasColumn('languages', $column), $column);
        }

        // Nothing to drop: the migration is a no-op.
        $this->migration()->up();
        $this->assertTrue(Schema::hasColumn('languages', 'language_code'));
    }

    public function test_drops_the_columns_of_an_older_install_and_keeps_the_rows(): void
    {
        if (DB::getDriverName() !== 'sqlite') {
            $this->markTestSkipped('Changes a table inside the test transaction, which MySQL commits implicitly.');
        }

        Schema::table('languages', function (Blueprint $table) {
            $table->string('charset')->default('utf-8');
            $table->smallInteger('is_master')->default(0);
            $table->string('version')->default('5.0.1');
            $table->integer('store_id')->default(0);
        });
        DB::table('languages')->insert(['name' => 'Tiếng Việt', 'language_code' => 'vi', 'is_master' => 1, 'store_id' => 3]);

        $this->migration()->up();

        foreach (self::COLUMNS as $column) {
            $this->assertFalse(Schema::hasColumn('languages', $column), $column);
        }
        $this->assertSame('Tiếng Việt', Language::query()->where('language_code', 'vi')->value('name'));

        $this->migration()->down();

        foreach (self::COLUMNS as $column) {
            $this->assertTrue(Schema::hasColumn('languages', $column), $column);
        }
    }

    public function test_one_default_language_across_the_whole_table(): void
    {
        $en = Language::factory()->default()->create();
        $vi = Language::factory()->create(['language_code' => 'vi', 'name' => 'Tiếng Việt']);

        $vi->update(['is_default' => true]);

        $this->assertFalse($en->fresh()->is_default);
        $this->assertSame(['vi'], Language::query()->where('is_default', true)->pluck('language_code')->all());
    }
}
