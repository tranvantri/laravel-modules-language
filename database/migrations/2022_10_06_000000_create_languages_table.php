<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Translations live in the language_translations table (see the 2026_12_14
     * migration). Older versions also created a "phrases" table here, and the
     * unused charset, is_master, version and store_id columns (dropped by the
     * 2026_12_16 migration).
     */
    public function up(): void
    {
        if (!Schema::hasTable($this->languagesTable())) {
            Schema::create($this->languagesTable(), function (Blueprint $table) {
                $table->increments('id');
                $table->string('name');
                $table->string('language_code');
                $table->string('direction')->default('ltr');
                $table->smallInteger('is_default')->default(0);
                $table->smallInteger('is_active')->default(1);
                $table->timestamps();
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // Created by older versions of this migration.
        Schema::dropIfExists('phrases');
        Schema::dropIfExists($this->languagesTable());
    }

    protected function languagesTable(): string
    {
        return config('modules-language.tables.languages', 'languages');
    }
};
