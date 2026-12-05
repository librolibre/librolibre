<?php

namespace Tests\Feature\Api\Admin;

use App\Models\Book;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * GET /admin/books (#53, RF-35, CU-19): every published book, for an admin to find and hide what's inappropriate.
 * Unlike the catalogue, nothing is left out: every status and every owner (suspended ones too).
 * Search by title, author or owner, filter by status, newest first, 20 per page (PaginatedBooks).
 */
class AdminBookListTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->admin()->create();
    }

    private function list(string $query = ''): TestResponse
    {
        return $this->withToken($this->admin->createToken('admin')->plainTextToken)->getJson('/api/admin/books'.$query);
    }

    /** @return list<int> */
    private function ids(TestResponse $response): array
    {
        return $response->assertOk()->json('data.*.id');
    }

    // ------------------------------------------------------------------
    // Access
    // ------------------------------------------------------------------

    /** Without a token, 401. */
    public function test_requires_a_token(): void
    {
        $this->getJson('/api/admin/books')->assertUnauthorized();
    }

    /** A user who isn't an admin: 403. */
    public function test_requires_an_admin(): void
    {
        $this->withToken(User::factory()->create()->createToken('test')->plainTextToken)
            ->getJson('/api/admin/books')
            ->assertForbidden();
    }

    // ------------------------------------------------------------------
    // The list
    // ------------------------------------------------------------------

    /** Every status and every owner, the suspended ones too: the admin has to be able to find any book. */
    public function test_lists_every_book(): void
    {
        $ids = collect(['available', 'locked', 'reserved', 'delivered', 'paused', 'hidden', 'withdrawn'])
            ->map(fn (string $status) => Book::factory()->status($status)->create()->id);
        $ids->push(Book::factory()->for(User::factory()->state(['status' => 'suspended']))->create()->id);

        $this->assertEqualsCanonicalizing($ids->all(), $this->ids($this->list()));
    }

    /** Newest first. */
    public function test_newest_first(): void
    {
        $older = Book::factory()->create(['created_at' => now()->subDays(2)]);
        $newest = Book::factory()->create(['created_at' => now()]);
        $middle = Book::factory()->create(['created_at' => now()->subDay()]);

        $this->assertSame([$newest->id, $middle->id, $older->id], $this->ids($this->list()));
    }

    /** Each book comes with its status and its owner (the admin page shows both). */
    public function test_books_come_with_status_and_owner(): void
    {
        $owner = User::factory()->create(['username' => 'Ane']);
        Book::factory()->for($owner)->status('paused')->create();

        $this->list()
            ->assertOk()
            ->assertJsonPath('data.0.status', 'paused')
            ->assertJsonPath('data.0.owner.id', $owner->id)
            ->assertJsonPath('data.0.owner.username', 'Ane');
    }

    // ------------------------------------------------------------------
    // Search and filter
    // ------------------------------------------------------------------

    /** @return array<string, array{string}> */
    public static function searches(): array
    {
        return [
            'title' => ['soledad'],
            'author' => ['GARCÍA'],
            'owner' => ['ane_lectora'],
        ];
    }

    /** q searches the title, the author or the owner's username, ignoring case. */
    #[DataProvider('searches')]
    public function test_q_searches_title_author_or_owner(string $q): void
    {
        $match = Book::factory()
            ->for(User::factory()->state(['username' => 'ane_lectora']))
            ->create(['title' => 'Cien años de soledad', 'author' => 'Gabriel García Márquez']);
        Book::factory()->create(['title' => 'Rayuela', 'author' => 'Julio Cortázar']);

        $this->assertSame([$match->id], $this->ids($this->list('?q='.urlencode($q))));
    }

    /** ?status= filters by one status (for example, the hidden books to review). */
    public function test_filters_by_status(): void
    {
        $hidden = Book::factory()->status('hidden')->create();
        Book::factory()->create();

        $this->assertSame([$hidden->id], $this->ids($this->list('?status=hidden')));
    }

    /** An unknown status is 422. */
    public function test_unknown_status_is_422(): void
    {
        $this->list('?status=sold')
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['status']);
    }

    /** 20 per page. */
    public function test_paginates_by_twenty(): void
    {
        Book::factory()->count(21)->create();

        $response = $this->list('?page=2')->assertOk();

        $this->assertCount(1, $response->json('data'));
        $this->assertSame(21, $response->json('meta.total'));
        $this->assertSame(20, $response->json('meta.per_page'));
    }
}
