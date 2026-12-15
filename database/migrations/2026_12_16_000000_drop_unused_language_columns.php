<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Versions before 1.1 created these columns on the languages table; nothing
 * reads them. Fresh installs never have them, so each drop is guarded.
 */
return new class extends Migration
{
    private const array COLUMNS = ['charset', 'is_master', 'version', 'store_id'];

    public function up(): void
    {
        $table = $this->languagesTable();

        if (! Schema::hasTable($table)) {
            return;
        }

        $columns = array_values(array_filter(self::COLUMNS, fn (string $column) => Schema::hasColumn($table, $column)));

        if ($columns !== []) {
            Schema::table($table, fn (Blueprint $blueprint) => $blueprint->dropColumn($columns));
        }
    }

    public function down(): void
    {
        $table = $this->languagesTable();

        if (! Schema::hasTable($table)) {
            return;
        }

        Schema::table($table, function (Blueprint $blueprint) use ($table) {
            if (! Schema::hasColumn($table, 'charset')) {
                $blueprint->string('charset')->default('utf-8')->after('language_code');
            }
            if (! Schema::hasColumn($table, 'is_master')) {
                $blueprint->smallInteger('is_master')->default(0);
            }
            if (! Schema::hasColumn($table, 'version')) {
                $blueprint->string('version')->default('5.0.1');
            }
            if (! Schema::hasColumn($table, 'store_id')) {
                $blueprint->integer('store_id')->default(0);
            }
        });
    }

    private function languagesTable(): string
    {
        return config('modules-language.tables.languages', 'languages');
    }
};
