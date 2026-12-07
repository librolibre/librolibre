<?php

namespace Tests\Feature\Api\Books;

use App\Models\Book;
use App\Models\Category;
use App\Models\Defect;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * GET /books/{book} (#49, RF-15, CU-04): a book's detail page, for visitors and logged-in users.
 *
 * Who sees it:
 * - hidden or withdrawn: only its owner; everyone else gets 404.
 * - available, locked, reserved, delivered, paused: everyone (offers and chats link to them;
 *   the front end hides the "request it" button).
 * - an owner who is suspended or deleted, or who has blocked me: 404, as in the catalogue and the profile.
 *   An owner I have blocked: I still see it, as their profile (blocked_by_me: true).
 */
class BookDetailTest extends TestCase
{
    use RefreshDatabase;

    // Vitoria-Gasteiz and Bilbao, about 50 km apart
    private const VITORIA = ['latitude' => 42.85, 'longitude' => -2.67];

    private const BILBAO = ['latitude' => 43.26, 'longitude' => -2.93];

    private User $owner;

    private Book $book;

    protected function setUp(): void
    {
        parent::setUp();

        $this->owner = User::factory()->create(['username' => 'Ane', ...self::BILBAO]);
        $this->book = Book::factory()->for($this->owner)->create(['title' => 'Cien años de soledad']);
        $this->book->categories()->attach(Category::firstOrCreate(['code' => 'novel'], ['name' => 'Novela']));
        $this->book->defects()->attach(Defect::firstOrCreate(['code' => 'underlining'], ['name' => 'Subrayado']));
        $this->book->photos()->create(['path' => 'book-photos/1.jpg', 'position' => 1]);
    }

    /**
     * GET /books/{book} as $viewer (null: a visitor). Each call starts clean: the test client
     * keeps the last token and the logged-in user between requests.
     */
    private function show(Book $book, ?User $viewer = null): TestResponse
    {
        $this->app['auth']->forgetGuards();

        $request = $viewer === null
            ? $this->withoutToken()
            : $this->withToken($viewer->createToken('test')->plainTextToken);

        return $request->getJson("/api/books/{$book->id}");
    }

    private function withStatus(string $status): Book
    {
        $this->book->forceFill(['status' => $status])->save();

        return $this->book;
    }

    // ------------------------------------------------------------------
    // The detail page
    // ------------------------------------------------------------------

    /** A visitor sees the whole detail page (the Book shape of the contract), without distance_km (RF-02). */
    public function test_a_visitor_sees_the_detail_page(): void
    {
        $response = $this->show($this->book)->assertOk();

        $response->assertJsonPath('data.id', $this->book->id)
            ->assertJsonPath('data.title', 'Cien años de soledad')
            ->assertJsonPath('data.categories.0.code', 'novel')
            // ->assertJsonPath('data.defects', ['underlining'])
            ->assertJsonPath('data.defects', [['code' => 'underlining', 'name' => 'Subrayado']])
            // The condition of the copy (#41), with its name
            ->assertJsonPath('data.condition', ['code' => 'good', 'name' => 'Bueno'])
            ->assertJsonPath('data.status', 'available')
            ->assertJsonPath('data.owner.id', $this->owner->id)
            ->assertJsonPath('data.owner.username', 'Ane')
            ->assertJsonPath('data.is_mine', false)
            ->assertJsonMissingPath('data.distance_km');
        $this->assertStringEndsWith('book-photos/1.jpg', $response->json('data.photos.0.url'));
        // The owner comes with their rating and exchanges (the front end shows them on the page)
        $this->assertArrayHasKey('average_rating', $response->json('data.owner'));
        $this->assertArrayHasKey('exchanges_count', $response->json('data.owner'));
    }

    /** Logged in with a location: the approximate distance to the owner, as in the catalogue. */
    public function test_a_logged_in_user_gets_the_distance(): void
    {
        $response = $this->show($this->book, User::factory()->create(self::VITORIA))->assertOk();

        $this->assertEqualsWithDelta(50, $response->json('data.distance_km'), 5);
    }

    /** Logged in without a location: distance_km is there, but null. */
    public function test_without_a_location_the_distance_is_null(): void
    {
        $response = $this->show($this->book, User::factory()->create())->assertOk();

        $this->assertArrayHasKey('distance_km', $response->json('data'));
        $this->assertNull($response->json('data.distance_km'));
    }

    /** The owner sees their own book with is_mine: true. */
    public function test_the_owner_sees_is_mine(): void
    {
        $this->show($this->book, $this->owner)
            ->assertOk()
            ->assertJsonPath('data.is_mine', true);
    }

    /** A book that doesn't exist: 404. */
    public function test_missing_book_is_404(): void
    {
        $this->getJson('/api/books/999999')->assertNotFound();
    }

    // ------------------------------------------------------------------
    // Statuses
    // ------------------------------------------------------------------

    /** @return array<string, array{string}> */
    public static function visibleStatuses(): array
    {
        return [
            'available' => ['available'],
            // Offered in another trade: it can still be requested (RN-07)
            'locked' => ['locked'],
            'reserved' => ['reserved'],
            // Offers and chats still link to these
            'delivered' => ['delivered'],
            'paused' => ['paused'],
        ];
    }

    /** These statuses are visible to everyone, and the page says which status the book is in. */
    #[DataProvider('visibleStatuses')]
    public function test_everyone_sees_these_statuses(string $status): void
    {
        $book = $this->withStatus($status);

        $this->show($book)->assertOk()->assertJsonPath('data.status', $status);
        $this->show($book, User::factory()->create())->assertOk()->assertJsonPath('data.status', $status);
    }

    /** @return array<string, array{string}> */
    public static function ownerOnlyStatuses(): array
    {
        return [
            'hidden' => ['hidden'],
            'withdrawn' => ['withdrawn'],
        ];
    }

    /** Hidden or withdrawn: 404 for a visitor and for any other user, 200 for the owner. */
    #[DataProvider('ownerOnlyStatuses')]
    public function test_only_the_owner_sees_a_hidden_or_withdrawn_book(string $status): void
    {
        $book = $this->withStatus($status);

        $this->show($book)->assertNotFound();
        $this->show($book, User::factory()->create())->assertNotFound();
        $this->show($book, $this->owner)->assertOk()->assertJsonPath('data.status', $status);
    }

    // ------------------------------------------------------------------
    // The owner
    // ------------------------------------------------------------------

    /** @return array<string, array{string}> */
    public static function inactiveOwners(): array
    {
        return [
            'suspended' => ['suspended'],
            'deleted' => ['deleted'],
        ];
    }

    /** The book of a suspended or deleted owner is not shown, as in the catalogue: 404. */
    #[DataProvider('inactiveOwners')]
    public function test_book_of_an_inactive_owner_is_404(string $status): void
    {
        $this->owner->forceFill(['status' => $status])->save();

        $this->show($this->book)->assertNotFound();
        $this->show($this->book, User::factory()->create())->assertNotFound();
    }

    /** If the owner has blocked me, their book is 404 for me (as their profile); others still see it. */
    public function test_owner_who_blocked_me_hides_the_book_from_me(): void
    {
        $me = User::factory()->create();
        $this->owner->blockedUsers()->attach($me);

        $this->show($this->book, $me)->assertNotFound();
        $this->show($this->book, User::factory()->create())->assertOk();
    }

    /** If I have blocked the owner, I still see the book, with blocked_by_me: true (as their profile). */
    public function test_i_still_see_the_book_of_someone_i_blocked(): void
    {
        $me = User::factory()->create();
        $me->blockedUsers()->attach($this->owner);

        $this->show($this->book, $me)
            ->assertOk()
            ->assertJsonPath('data.owner.blocked_by_me', true);
    }
}
