<?php

namespace Tests\Feature\Api\Books;

use App\Models\Book;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * GET /me/books (#45, «Mi biblioteca»): my books with their status, paginated (PaginatedBooks in the contract).
 * Withdrawn books are never listed: withdrawing is how a book leaves the library.
 */
class MyBooksTest extends TestCase
{
    use RefreshDatabase;

    private User $me;

    protected function setUp(): void
    {
        parent::setUp();

        $this->me = User::factory()->create();
    }

    private function myBooks(string $query = ''): TestResponse
    {
        return $this->withToken($this->me->createToken('test')->plainTextToken)->getJson('/api/me/books'.$query);
    }

    /** Without a token, 401. */
    public function test_requires_a_token(): void
    {
        $this->getJson('/api/me/books')->assertUnauthorized();
    }

    /** Only my books, in every status except withdrawn; never someone else's. */
    public function test_lists_only_my_books_except_withdrawn(): void
    {
        $mine = collect(['available', 'locked', 'reserved', 'delivered', 'paused', 'hidden'])
            ->map(fn (string $status) => Book::factory()->for($this->me)->status($status)->create()->id);
        Book::factory()->for($this->me)->status('withdrawn')->create();
        Book::factory()->create();

        $ids = $this->myBooks()->assertOk()->json('data.*.id');

        $this->assertEqualsCanonicalizing($mine->all(), $ids);
    }

    /** Each book comes with its status and is_mine: true (the front shows a badge per status). */
    public function test_books_come_with_their_status(): void
    {
        Book::factory()->for($this->me)->status('paused')->create();

        $this->myBooks()
            ->assertOk()
            ->assertJsonPath('data.0.status', 'paused')
            ->assertJsonPath('data.0.is_mine', true)
            ->assertJsonPath('data.0.owner.id', $this->me->id);
    }

    /** ?status= filters by one status. */
    public function test_filters_by_status(): void
    {
        $paused = Book::factory()->for($this->me)->status('paused')->create();
        Book::factory()->for($this->me)->status('available')->create();

        $this->assertSame([$paused->id], $this->myBooks('?status=paused')->assertOk()->json('data.*.id'));
    }

    /** @return array<string, array{string}> */
    public static function invalidStatuses(): array
    {
        return [
            // Never listed, so asking for it is a front-end bug: 422 instead of a silent empty list
            'withdrawn' => ['withdrawn'],
            'unknown' => ['sold'],
        ];
    }

    /** ?status=withdrawn or an unknown status is 422. */
    #[DataProvider('invalidStatuses')]
    public function test_invalid_status_filter_is_422(string $status): void
    {
        $this->myBooks("?status=$status")
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['status']);
    }

    /** 20 per page, like the catalogue. */
    public function test_paginates_by_twenty(): void
    {
        Book::factory()->for($this->me)->count(21)->create();

        $response = $this->myBooks('?page=2')->assertOk();

        $this->assertCount(1, $response->json('data'));
        $this->assertSame(21, $response->json('meta.total'));
        $this->assertSame(20, $response->json('meta.per_page'));
    }
}
