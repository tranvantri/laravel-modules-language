<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    protected function table(): string
    {
        return config('modules-language.tables.model_translations', 'language_model_translations');
    }

    public function up(): void
    {
        if (Schema::hasTable($this->table())) {
            return;
        }

        Schema::create($this->table(), function (Blueprint $table) {
            $table->id();
            $table->string('translatable_type');
            // String, so models with integer and UUID keys share this table.
            $table->string('translatable_id', 64);
            $table->string('locale', 16);
            $table->string('field', 64);
            $table->longText('value');
            $table->timestamps();

            $table->unique(['translatable_type', 'translatable_id', 'locale', 'field'], 'language_model_translations_unique');
            $table->index(['translatable_type', 'locale', 'field'], 'language_model_translations_lookup');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists($this->table());
    }
};
