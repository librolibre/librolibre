<?php

// namespace Feature\Api\ReferenceData;

namespace Tests\Feature\Api\ReferenceData;

use Database\Seeders\LanguageSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LanguagesTest extends TestCase
{
    use RefreshDatabase;

    /** GET /languages returns the languages of the seeder and of the add_more_languages migration. */
    public function test_languages_returns_all_the_languages(): void
    {
        $this->seed(LanguageSeeder::class);
        $expected = [
            'es', 'eu', 'en', 'fr', 'ca', 'gl', 'de', 'pt', 'it',
            'ar', 'zh', 'ko', 'ja', 'nl', 'pl', 'ro', 'ru', 'uk', 'zz',
        ];

        $response = $this->getJson('/api/languages');

        $response->assertOk();
        $this->assertEqualsCanonicalizing($expected, $response->json('data.*.code'));
    }

    /** Each language only has code and name (no id or timestamps), like Language in the contract. */
    public function test_languages_only_show_code_and_name(): void
    {
        $this->seed(LanguageSeeder::class);

        $response = $this->getJson('/api/languages');

        $response->assertJsonPath('data.0', fn (array $language) => array_keys($language) === ['code', 'name']);
        $response->assertJsonFragment(['code' => 'eu', 'name' => 'Euskera']);
    }

    /** Sorted by name in Spanish (Árabe next to Alemán), so the list is easy to scan, and «Otro idioma» last. */
    public function test_languages_are_sorted_by_name(): void
    {
        $this->seed(LanguageSeeder::class);

        $response = $this->getJson('/api/languages');

        $this->assertSame(
            [
                'Alemán', 'Árabe', 'Catalán', 'Chino', 'Coreano', 'Español', 'Euskera', 'Francés', 'Gallego', 'Inglés',
                'Italiano', 'Japonés', 'Neerlandés', 'Polaco', 'Portugués', 'Rumano', 'Ruso', 'Ucraniano', 'Otro idioma',
            ],
            $response->json('data.*.name'),
        );
    }

    /** The list is public: visitors need it too (book filters, for example). */
    public function test_languages_do_not_require_a_token(): void
    {
        $this->getJson('/api/languages')->assertOk();
    }
}
