<?php

namespace Tests\Feature\Api\Books;

use App\Models\Book;
use App\Models\Defect;
use App\Models\User;
use Database\Seeders\BindingTypeSeeder;
use Database\Seeders\BookConditionSeeder;
use Database\Seeders\CategorySeeder;
use Database\Seeders\DefectSeeder;
use Database\Seeders\LanguageSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * POST /books (#39, RF-06 a RF-11): a user publishes a book, from an ISBN lookup or typed by hand.
 * Expected shape: BookInput (request) and Book (response) in docs/api/openapi.yaml.
 *
 * Categories, language, binding type, condition and defects travel as codes ("novel", "es", "paperback"…),
 * never as ids: the API turns them into the ids of the lookup tables.
 */
class StoreBookTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private string $token;

    protected function setUp(): void
    {
        parent::setUp();

        // The lookup tables, with the same codes as production
        $this->seed([
            CategorySeeder::class,
            LanguageSeeder::class,
            BindingTypeSeeder::class,
            BookConditionSeeder::class,
            DefectSeeder::class,
        ]);

        $this->user = User::factory()->create();
        $this->token = $this->user->createToken('test')->plainTextToken;
    }

    /**
     * Only the required fields. $changes replaces or adds fields.
     *
     * @param  array<string, mixed>  $changes
     * @return array<string, mixed>
     */
    private function validBook(array $changes = []): array
    {
        return array_merge([
            'title' => 'Don Quijote de la Mancha',
            'author' => 'Miguel de Cervantes Saavedra',
            'categories' => ['novel'],
            'language' => 'es',
            'binding_type' => 'paperback',
            'condition' => 'good',
            'is_donation' => false,
        ], $changes);
    }

    /** @param  array<string, mixed>  $book */
    private function publish(array $book): TestResponse
    {
        return $this->withToken($this->token)->postJson('/api/books', $book);
    }

    // ------------------------------------------------------------------
    // Access
    // ------------------------------------------------------------------

    /** Without a token, 401 and nothing is created. */
    public function test_publishing_requires_a_token(): void
    {
        $this->postJson('/api/books', $this->validBook())->assertUnauthorized();

        $this->assertDatabaseCount('books', 0);
    }

    // ------------------------------------------------------------------
    // Created
    // ------------------------------------------------------------------

    /** With only the required fields: 201, the user is the owner and the book is available. */
    public function test_book_with_required_fields_is_created(): void
    {
        $response = $this->publish($this->validBook());

        $response->assertCreated()
            ->assertJsonPath('data.title', 'Don Quijote de la Mancha')
            ->assertJsonPath('data.status', 'available')
            ->assertJsonPath('data.owner.id', $this->user->id)
            ->assertJsonPath('data.is_mine', true)
            ->assertJsonPath('data.photos', []);

        $this->assertDatabaseHas('books', [
            'id' => $response->json('data.id'),
            'user_id' => $this->user->id,
            'title' => 'Don Quijote de la Mancha',
            'status' => 'available',
            'is_donation' => false,
        ]);
    }

    /** Every optional field is saved and comes back in the response, with codes (not ids). */
    public function test_all_fields_are_saved(): void
    {
        $response = $this->publish($this->validBook([
            'isbn' => '9788420412146',
            'publisher' => 'Real Academia Española / Alfaguara',
            'publication_year' => 2015,
            'publication_place' => 'Madrid',
            'edition_name' => 'Edición del IV Centenario',
            'page_count' => 1249,
            'dimensions' => '24 x 16 cm',
            'weight' => 1350.5,
            'cover_url' => 'https://covers.openlibrary.org/b/id/12345-L.jpg',
            'categories' => ['novel', 'history'],
            'condition' => 'very_good',
            'binding_type' => 'hardcover',
            'defects' => ['underlining', 'folded_pages'],
            'is_donation' => true,
            'notes' => 'Algún subrayado a lápiz en los primeros capítulos.',
        ]));

        $response->assertCreated()
            ->assertJsonPath('data.isbn', '9788420412146')
            ->assertJsonPath('data.publisher', 'Real Academia Española / Alfaguara')
            ->assertJsonPath('data.publication_year', 2015)
            ->assertJsonPath('data.publication_place', 'Madrid')
            ->assertJsonPath('data.edition_name', 'Edición del IV Centenario')
            ->assertJsonPath('data.page_count', 1249)
            ->assertJsonPath('data.dimensions', '24 x 16 cm')
            ->assertJsonPath('data.weight', 1350.5)
            ->assertJsonPath('data.cover_url', 'https://covers.openlibrary.org/b/id/12345-L.jpg')
            // ->assertJsonPath('data.language', 'es')
            // Ahora llega con código y nombre, como las categorías - Laurence
            ->assertJsonPath('data.language', ['code' => 'es', 'name' => 'Español'])
            // ->assertJsonPath('data.binding_type', 'hardcover')
            ->assertJsonPath('data.binding_type', ['code' => 'hardcover', 'name' => 'Tapa dura'])
            // ->assertJsonPath('data.condition', 'very_good')
            ->assertJsonPath('data.condition', ['code' => 'very_good', 'name' => 'Muy bueno'])
            ->assertJsonPath('data.is_donation', true)
            ->assertJsonPath('data.notes', 'Algún subrayado a lápiz en los primeros capítulos.');

        // Categories come back as {code, name}; defects as codes
        $this->assertEqualsCanonicalizing(['novel', 'history'], $response->json('data.categories.*.code'));
        // $this->assertEqualsCanonicalizing(['underlining', 'folded_pages'], $response->json('data.defects'));
        // Ahora llega con código y nombre, como las categorías - Laurence
        $this->assertEqualsCanonicalizing(
            [['code' => 'underlining', 'name' => 'Subrayado o resaltado'], ['code' => 'folded_pages', 'name' => 'Páginas dobladas']],
            $response->json('data.defects'),
        );

        // And they are really in the pivot tables, not only in the response
        $book = Book::findOrFail($response->json('data.id'));
        $this->assertEqualsCanonicalizing(['novel', 'history'], $book->categories->pluck('code')->all());
        $this->assertEqualsCanonicalizing(['underlining', 'folded_pages'], $book->defects->pluck('code')->all());
    }

    /** Without ISBN (added by hand, RF-08) the book can also be published. */
    public function test_book_without_isbn_can_be_published(): void
    {
        $this->publish($this->validBook(['isbn' => null]))
            ->assertCreated()
            ->assertJsonPath('data.isbn', null);
    }

    /** Defects are optional: without them the book has none. */
    public function test_book_without_defects_has_an_empty_list(): void
    {
        $this->publish($this->validBook())
            ->assertCreated()
            ->assertJsonPath('data.defects', []);
    }

    /** user_id and status are ours: sending them changes neither the owner nor the status. */
    public function test_owner_and_status_cannot_be_chosen(): void
    {
        $someoneElse = User::factory()->create();

        $response = $this->publish($this->validBook([
            'user_id' => $someoneElse->id,
            'status' => 'reserved',
        ]));

        $response->assertCreated();
        $this->assertDatabaseHas('books', [
            'id' => $response->json('data.id'),
            'user_id' => $this->user->id,
            'status' => 'available',
        ]);
    }

    // ------------------------------------------------------------------
    // ISBN (same cleaning and rule as GET /isbn/{isbn})
    // ------------------------------------------------------------------

    /** The ISBN is saved clean: the column is 13 characters and the catalogue searches by it. */
    public function test_isbn_is_saved_without_hyphens(): void
    {
        $response = $this->publish($this->validBook(['isbn' => '978-84-204-1214-6']));

        $response->assertCreated()->assertJsonPath('data.isbn', '9788420412146');
        $this->assertDatabaseHas('books', ['id' => $response->json('data.id'), 'isbn' => '9788420412146']);
    }

    /** A malformed ISBN or a wrong check digit is 422, as in GET /isbn/{isbn}. */
    public function test_invalid_isbn_is_rejected(): void
    {
        $this->publish($this->validBook(['isbn' => '9788420412147']))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['isbn']);

        $this->assertDatabaseCount('books', 0);
    }

    // ------------------------------------------------------------------
    // Validation
    // ------------------------------------------------------------------

    /** @return array<string, array{string}> */
    public static function requiredFields(): array
    {
        return [
            'title' => ['title'],
            'author' => ['author'],
            'language' => ['language'],
            'binding_type' => ['binding_type'],
            'condition' => ['condition'],
            'categories' => ['categories'],
            'is_donation' => ['is_donation'],
        ];
    }

    /** Without a required field: 422 with the error on that field, and nothing is created. */
    #[DataProvider('requiredFields')]
    public function test_required_field_is_missing(string $field): void
    {
        $book = $this->validBook();
        unset($book[$field]);

        $this->publish($book)
            ->assertUnprocessable()
            ->assertJsonValidationErrors([$field]);

        $this->assertDatabaseCount('books', 0);
    }

    /** At least one category (an empty list is like no list). */
    public function test_categories_cannot_be_empty(): void
    {
        $this->publish($this->validBook(['categories' => []]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['categories']);
    }

    /** The same defect twice is 422 (#41): the pivot table has one row per book and defect. */
    public function test_repeated_defect_is_rejected(): void
    {
        $this->publish($this->validBook(['defects' => ['underlining', 'underlining']]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['defects.0']);

        $this->assertDatabaseCount('books', 0);
    }

    /** Any combination of the 14 defects, all of them included (#41). */
    public function test_all_fourteen_defects_can_be_chosen(): void
    {
        $all = Defect::pluck('code')->all();
        $this->assertCount(14, $all);

        $response = $this->publish($this->validBook(['defects' => $all]))->assertCreated();

        $this->assertEqualsCanonicalizing($all, array_column($response->json('data.defects'), 'code'));
        $this->assertDatabaseCount('book_defect', 14);
    }

    // ------------------------------------------------------------------
    // is_donation (#43)
    // ------------------------------------------------------------------

    /** @return array<string, array{mixed, bool}> */
    public static function booleans(): array
    {
        return [
            'true' => [true, true],
            'false' => [false, false],
            // A number is valid too: with emulated prepares it has to reach PostgreSQL as a real boolean
            'the number 1' => [1, true],
            'the number 0' => [0, false],
            'the text "1"' => ['1', true],
            'the text "0"' => ['0', false],
        ];
    }

    /** Every value the boolean rule accepts is saved as a boolean, never a 500. */
    #[DataProvider('booleans')]
    public function test_is_donation_accepts_any_boolean_value(mixed $value, bool $saved): void
    {
        $this->publish($this->validBook(['is_donation' => $value]))
            ->assertCreated()
            ->assertJsonPath('data.is_donation', $saved);

        $this->assertDatabaseHas('books', ['is_donation' => $saved]);
    }

    /** @return array<string, array{mixed}> */
    public static function notBooleans(): array
    {
        return [
            'a word' => ['maybe'],
            'Spanish yes' => ['si'],
            'the text "true"' => ['true'],
            'another number' => [2],
        ];
    }

    /** is_donation that isn't a boolean: 422 and nothing is created. */
    #[DataProvider('notBooleans')]
    public function test_is_donation_must_be_a_boolean(mixed $value): void
    {
        $this->publish($this->validBook(['is_donation' => $value]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['is_donation']);

        $this->assertDatabaseCount('books', 0);
    }

    /** @return array<string, array{string, mixed, string}> */
    public static function unknownCodes(): array
    {
        return [
            'language' => ['language', 'xx', 'language'],
            'binding_type' => ['binding_type', 'spiral', 'binding_type'],
            'condition' => ['condition', 'perfect', 'condition'],
            'category' => ['categories', ['novel', 'not_a_category'], 'categories.1'],
            'defect' => ['defects', ['not_a_defect'], 'defects.0'],
        ];
    }

    /** A code that doesn't exist in its lookup table is 422 (never a 500 from the foreign key). */
    #[DataProvider('unknownCodes')]
    public function test_unknown_code_is_rejected(string $field, mixed $value, string $errorKey): void
    {
        $this->publish($this->validBook([$field => $value]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors([$errorKey]);

        $this->assertDatabaseCount('books', 0);
    }
}
