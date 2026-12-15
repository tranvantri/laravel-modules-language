<?php

namespace Nwidart\Modules\Language\Tests\Feature;

use Illuminate\Support\Facades\Validator;
use Nwidart\Modules\Language\Support\TranslationRules;
use Nwidart\Modules\Language\Tests\TestCase;

class TranslationRulesTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->seedLanguages();
    }

    /**
     * @param array<string, mixed> $data
     * @return array<string, list<string>>
     */
    private function errors(array $data): array
    {
        $rules = TranslationRules::make(['title' => 'required|string|max:20', 'body' => ['required', 'string'], 'excerpt' => 'nullable|string']);

        return Validator::make($data, $rules, [], TranslationRules::attributes(['title', 'body', 'excerpt']))->errors()->toArray();
    }

    public function test_default_language_is_required(): void
    {
        $errors = $this->errors(['translations' => ['vi' => ['title' => 'Chào', 'body' => 'Nội dung']]]);

        $this->assertArrayHasKey('translations', $errors);
        $this->assertArrayHasKey('translations.en.title', $errors);
        $this->assertArrayHasKey('translations.en.body', $errors);
        $this->assertStringContainsString('title (en)', $errors['translations.en.title'][0]);
    }

    public function test_other_languages_are_optional_as_a_whole(): void
    {
        $this->assertSame([], $this->errors(['translations' => [
            'en' => ['title' => 'Hi', 'body' => 'Body'],
            'vi' => ['title' => null, 'body' => null, 'excerpt' => null],
        ]]));
    }

    public function test_a_started_language_needs_its_required_fields(): void
    {
        $errors = $this->errors(['translations' => [
            'en' => ['title' => 'Hi', 'body' => 'Body'],
            'vi' => ['title' => 'Chào'],
        ]]);

        $this->assertSame(['translations.vi.body'], array_keys($errors));
    }

    public function test_other_rules_still_apply_to_other_languages(): void
    {
        $errors = $this->errors(['translations' => [
            'en' => ['title' => 'Hi', 'body' => 'Body'],
            'ja' => ['title' => str_repeat('長', 21), 'body' => 'x'],
        ]]);

        $this->assertSame(['translations.ja.title'], array_keys($errors));
    }

    public function test_inactive_or_unknown_locales_and_fields_are_rejected(): void
    {
        $errors = $this->errors(['translations' => [
            'en' => ['title' => 'Hi', 'body' => 'Body', 'secret' => 'x'],
            'fr' => ['title' => 'Salut', 'body' => 'Corps'],
        ]]);

        $this->assertArrayHasKey('translations', $errors);
        $this->assertArrayHasKey('translations.en', $errors);
    }
}
