<?php

namespace Tests\Feature\Api\Books;

use App\Models\Book;
use App\Models\Category;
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
 * PUT /books/{book} (#45, RF-12): the owner edits the book's data.
 * Same body as POST /books (BookInput) and the same validation. PUT replaces the whole record:
 * the categories and defects sent are the new lists.
 *
 * Order of the checks: 404 (no book) → 403 (not mine) → 422 (invalid data) → 409 (status doesn't allow it).
 */
class UpdateBookTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private Book $book;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed([
            CategorySeeder::class,
            LanguageSeeder::class,
            BindingTypeSeeder::class,
            BookConditionSeeder::class,
            DefectSeeder::class,
        ]);

        $this->owner = User::factory()->create();
        $this->book = Book::factory()->for($this->owner)->create(['title' => 'Título antiguo']);
        $this->book->categories()->attach(Category::where('code', 'novel')->value('id'));
        $this->book->defects()->attach(Defect::where('code', 'underlining')->value('id'));
    }

    /**
     * A full valid body (PUT sends everything). $changes replaces or adds fields.
     *
     * @param  array<string, mixed>  $changes
     * @return array<string, mixed>
     */
    private function validBook(array $changes = []): array
    {
        return array_merge([
            'title' => 'Don Quijote de la Mancha',
            'author' => 'Miguel de Cervantes Saavedra',
            'categories' => ['history'],
            'language' => 'eu',
            'binding_type' => 'hardcover',
            'condition' => 'very_good',
            'defects' => ['folded_pages'],
            'is_donation' => true,
        ], $changes);
    }

    /** @param  array<string, mixed>  $body */
    private function edit(User $user, Book $book, array $body): TestResponse
    {
        return $this->withToken($user->createToken('test')->plainTextToken)
            ->putJson("/api/books/{$book->id}", $body);
    }

    // ------------------------------------------------------------------
    // Access
    // ------------------------------------------------------------------

    /** Without a token, 401 and nothing changes. */
    public function test_editing_requires_a_token(): void
    {
        $this->putJson("/api/books/{$this->book->id}", $this->validBook())->assertUnauthorized();

        $this->assertDatabaseHas('books', ['id' => $this->book->id, 'title' => 'Título antiguo']);
    }

    /** Someone else's book: 403 and nothing changes. */
    public function test_only_the_owner_can_edit(): void
    {
        $this->edit(User::factory()->create(), $this->book, $this->validBook())->assertForbidden();

        $this->assertDatabaseHas('books', ['id' => $this->book->id, 'title' => 'Título antiguo']);
    }

    /** 403 comes before 422: a stranger never learns anything about the book, not even with invalid data. */
    public function test_a_stranger_gets_403_even_with_invalid_data(): void
    {
        $this->edit(User::factory()->create(), $this->book, ['title' => ''])->assertForbidden();
    }

    /** A book that doesn't exist: 404. */
    public function test_missing_book_is_404(): void
    {
        $this->withToken($this->owner->createToken('test')->plainTextToken)
            ->putJson('/api/books/999999', $this->validBook())
            ->assertNotFound();
    }

    // ------------------------------------------------------------------
    // Edited
    // ------------------------------------------------------------------

    /** The owner edits the book: 200, the new data is saved and comes back with codes (not ids). */
    public function test_owner_edits_the_book(): void
    {
        $response = $this->edit($this->owner, $this->book, $this->validBook());

        $response->assertOk()
            ->assertJsonPath('data.id', $this->book->id)
            ->assertJsonPath('data.title', 'Don Quijote de la Mancha')
            // ->assertJsonPath('data.language', 'eu')
            // Ahora llega con código y nombre, como las categorías - Laurence
            ->assertJsonPath('data.language', ['code' => 'eu', 'name' => 'Euskera'])
            // ->assertJsonPath('data.binding_type', 'hardcover')
            ->assertJsonPath('data.binding_type', ['code' => 'hardcover', 'name' => 'Tapa dura'])
            // ->assertJsonPath('data.condition', 'very_good')
            ->assertJsonPath('data.condition', ['code' => 'very_good', 'name' => 'Muy bueno'])
            ->assertJsonPath('data.is_donation', true)
            ->assertJsonPath('data.is_mine', true);

        $this->assertDatabaseHas('books', [
            'id' => $this->book->id,
            'title' => 'Don Quijote de la Mancha',
            'is_donation' => true,
        ]);
    }

    /** PUT replaces the lists: the old category and defect are gone, only the new ones remain. */
    public function test_categories_and_defects_are_replaced(): void
    {
        $this->edit($this->owner, $this->book, $this->validBook())->assertOk();

        $this->book->refresh();
        $this->assertSame(['history'], $this->book->categories->pluck('code')->all());
        $this->assertSame(['folded_pages'], $this->book->defects->pluck('code')->all());
    }

    /** An empty defects list removes them all (the book was fixed or described better). */
    public function test_empty_defects_list_removes_them(): void
    {
        $this->edit($this->owner, $this->book, $this->validBook(['defects' => []]))
            ->assertOk()
            ->assertJsonPath('data.defects', []);

        $this->assertDatabaseMissing('book_defect', ['book_id' => $this->book->id]);
    }

    /** PUT replaces the whole record: an optional field left out is cleared, not kept. */
    public function test_fields_left_out_are_cleared(): void
    {
        $this->book->forceFill(['publisher' => 'Alfaguara', 'notes' => 'Subrayado a lápiz.'])->save();

        $this->edit($this->owner, $this->book, $this->validBook())
            ->assertOk()
            ->assertJsonPath('data.publisher', null)
            ->assertJsonPath('data.notes', null);
    }

    /** The modality can be changed when editing, also sent as a number (1 / 0), in both directions (#43). */
    public function test_is_donation_can_be_changed_with_a_number(): void
    {
        $this->edit($this->owner, $this->book, $this->validBook(['is_donation' => 1]))
            ->assertOk()
            ->assertJsonPath('data.is_donation', true);
        $this->assertDatabaseHas('books', ['id' => $this->book->id, 'is_donation' => true]);

        $this->edit($this->owner, $this->book, $this->validBook(['is_donation' => 0]))
            ->assertOk()
            ->assertJsonPath('data.is_donation', false);
        $this->assertDatabaseHas('books', ['id' => $this->book->id, 'is_donation' => false]);
    }

    /** user_id and status are ours: sending them changes neither the owner nor the status. */
    public function test_owner_and_status_cannot_be_changed(): void
    {
        $this->edit($this->owner, $this->book, $this->validBook([
            'user_id' => User::factory()->create()->id,
            'status' => 'reserved',
        ]))->assertOk();

        $this->assertDatabaseHas('books', [
            'id' => $this->book->id,
            'user_id' => $this->owner->id,
            'status' => 'available',
        ]);
    }

    /** The ISBN is cleaned the same way as in POST /books. */
    public function test_isbn_is_saved_without_hyphens(): void
    {
        $this->edit($this->owner, $this->book, $this->validBook(['isbn' => '978-84-204-1214-6']))
            ->assertOk()
            ->assertJsonPath('data.isbn', '9788420412146');
    }

    // ------------------------------------------------------------------
    // Validation (the same rules as POST /books)
    // ------------------------------------------------------------------

    /** Without a required field, 422 and nothing changes. */
    public function test_required_field_is_missing(): void
    {
        $book = $this->validBook();
        unset($book['title']);

        $this->edit($this->owner, $this->book, $book)
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['title']);

        $this->assertDatabaseHas('books', ['id' => $this->book->id, 'title' => 'Título antiguo']);
    }

    /** An unknown code is 422, never a 500 from the foreign key. */
    public function test_unknown_code_is_rejected(): void
    {
        $this->edit($this->owner, $this->book, $this->validBook(['language' => 'xx']))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['language']);
    }

    // ------------------------------------------------------------------
    // Status
    // ------------------------------------------------------------------

    /** @return array<string, array{string}> */
    public static function finalStatuses(): array
    {
        return [
            'withdrawn' => ['withdrawn'],
            'delivered' => ['delivered'],
        ];
    }

    /** A withdrawn or delivered book can't be edited any more: 409 INVALID_STATUS, and nothing changes. */
    #[DataProvider('finalStatuses')]
    public function test_withdrawn_or_delivered_book_cannot_be_edited(string $status): void
    {
        $this->book->forceFill(['status' => $status])->save();

        $this->edit($this->owner, $this->book, $this->validBook())
            ->assertConflict()
            ->assertJsonPath('code', 'INVALID_STATUS');

        $this->assertDatabaseHas('books', ['id' => $this->book->id, 'title' => 'Título antiguo']);
    }

    /** @return array<string, array{string}> */
    public static function editableStatuses(): array
    {
        return [
            'available' => ['available'],
            'locked' => ['locked'],
            'reserved' => ['reserved'],
            'paused' => ['paused'],
            // Hidden by an admin: the owner can fix what was wrong
            'hidden' => ['hidden'],
        ];
    }

    /** Every other status can be edited, and editing doesn't change the status. */
    #[DataProvider('editableStatuses')]
    public function test_other_statuses_can_be_edited(string $status): void
    {
        $this->book->forceFill(['status' => $status])->save();

        $this->edit($this->owner, $this->book, $this->validBook())
            ->assertOk()
            ->assertJsonPath('data.status', $status);
    }
}
