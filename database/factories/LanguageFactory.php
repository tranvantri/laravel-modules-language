<?php

namespace Nwidart\Modules\Language\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Attributes\UseModel;
use Illuminate\Database\Eloquent\Factories\Factory;
use Nwidart\Modules\Language\Models\Language;

/**
 * @extends Factory<Language>
 */
#[UseModel(Language::class)]
class LanguageFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => 'English',
            'language_code' => 'en',
            'charset' => 'utf-8',
            'direction' => 'ltr',
            'is_default' => false,
            'is_active' => true,
            'is_master' => false,
            'store_id' => 0,
        ];
    }

    public function default(): static
    {
        return $this->state(['is_default' => true]);
    }

    public function inactive(): static
    {
        return $this->state(['is_active' => false]);
    }
}
