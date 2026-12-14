<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    protected function table(): string
    {
        return config('modules-language.tables.translations', 'language_translations');
    }

    public function up(): void
    {
        if (!Schema::hasTable($this->table())) {
            Schema::create($this->table(), function (Blueprint $table) {
                $table->id();
                $table->string('locale', 16);
                $table->string('namespace', 64)->default('*');
                $table->string('group', 128);
                $table->string('key');
                $table->text('value');
                $table->timestamps();

                // Also serves the loader query: locale + namespace + group.
                $table->unique(['locale', 'namespace', 'group', 'key'], 'language_translations_unique');
                $table->index(['namespace', 'group', 'key'], 'language_translations_lookup');
            });
        }

        $this->importLegacyPhrases();
    }

    public function down(): void
    {
        Schema::dropIfExists($this->table());
    }

    /**
     * Copy rows from the old "phrases" table (one JSON column with every locale)
     * into one row per locale. The old table is left in place; drop it yourself
     * once you have checked the data.
     */
    protected function importLegacyPhrases(): void
    {
        if (!Schema::hasTable('phrases')) {
            return;
        }

        $now = now();

        DB::table('phrases')->orderBy('id')->chunkById(500, function ($phrases) use ($now) {
            $rows = [];

            foreach ($phrases as $phrase) {
                $namespace = $phrase->group === '*' ? '*' : $phrase->group;
                $fullKey = $phrase->key;

                // Old module keys were stored as "{namespace}.{group}.{key}".
                if ($namespace !== '*' && str_starts_with($fullKey, $namespace . '.')) {
                    $fullKey = substr($fullKey, strlen($namespace) + 1);
                }

                [$group, $key] = str_contains($fullKey, '.')
                    ? explode('.', $fullKey, 2)
                    : ['*', $fullKey];

                if ($group === '*') {
                    $namespace = '*';
                }

                $texts = json_decode((string) $phrase->text, true);

                if (!is_array($texts)) {
                    continue;
                }

                foreach ($texts as $locale => $value) {
                    if (!is_scalar($value)) {
                        continue;
                    }

                    $rows[] = [
                        'locale' => (string) $locale,
                        'namespace' => $namespace,
                        'group' => $group,
                        'key' => $key,
                        'value' => (string) $value,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ];
                }
            }

            foreach (array_chunk($rows, 500) as $chunk) {
                DB::table($this->table())->insertOrIgnore($chunk);
            }
        });
    }
};
