<?php

namespace Tests\Feature\Api\Books;

use App\Models\Book;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Pause, resume and withdraw a book (#45, RF-12, CU-05). Only the owner (403 otherwise).
 *
 *     available ──pause──▶ paused ──resume──▶ available
 *     (almost) any ──DELETE──▶ withdrawn (final: the row stays, it just leaves every list)
 *
 * A transition that isn't allowed is 409 with a code (BusinessRuleError in the contract):
 * INVALID_STATUS in general, BOOK_RESERVED when withdrawing a book promised in an accepted trade.
 */
class BookStatusTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();

        $this->owner = User::factory()->create();
    }

    private function ownBook(string $status = 'available'): Book
    {
        return Book::factory()->for($this->owner)->status($status)->create();
    }

    /** POST /books/{book}/pause or /resume, or DELETE /books/{book} for "withdraw". */
    private function act(string $action, Book $book, ?User $user = null): TestResponse
    {
        $request = $this->withToken(($user ?? $this->owner)->createToken('test')->plainTextToken);

        return $action === 'withdraw'
            ? $request->deleteJson("/api/books/{$book->id}")
            : $request->postJson("/api/books/{$book->id}/{$action}");
    }

    private function assertStatus(Book $book, string $status): void
    {
        $this->assertDatabaseHas('books', ['id' => $book->id, 'status' => $status]);
    }

    /**
     * The catalogue as a visitor sees it. The test client keeps the last token and the logged-in user,
     * and the catalogue never lists your own books: without this, "not in the catalogue" always passes.
     *
     * @return list<int>
     */
    private function catalogIds(): array
    {
        $this->app['auth']->forgetGuards();

        return $this->withoutToken()->getJson('/api/catalog')->assertOk()->json('data.*.id');
    }

    // ------------------------------------------------------------------
    // Access (the three actions)
    // ------------------------------------------------------------------

    /** @return array<string, array{string}> */
    public static function actions(): array
    {
        return [
            'pause' => ['pause'],
            'resume' => ['resume'],
            'withdraw' => ['withdraw'],
        ];
    }

    /** Without a token, 401 and the status doesn't change. */
    #[DataProvider('actions')]
    public function test_actions_require_a_token(string $action): void
    {
        $book = $this->ownBook('available');

        $response = $action === 'withdraw'
            ? $this->deleteJson("/api/books/{$book->id}")
            : $this->postJson("/api/books/{$book->id}/{$action}");

        $response->assertUnauthorized();
        $this->assertStatus($book, 'available');
    }

    /** Pausing, resuming or withdrawing someone else's book is 403, and the status doesn't change. */
    #[DataProvider('actions')]
    public function test_only_the_owner_can_change_the_status(string $action): void
    {
        // A status from which the action WOULD be allowed, so the 403 is only about the owner
        $book = $this->ownBook($action === 'resume' ? 'paused' : 'available');

        $this->act($action, $book, User::factory()->create())->assertForbidden();

        $this->assertStatus($book, $action === 'resume' ? 'paused' : 'available');
    }

    /** A book that doesn't exist: 404. */
    #[DataProvider('actions')]
    public function test_missing_book_is_404(string $action): void
    {
        $request = $this->withToken($this->owner->createToken('test')->plainTextToken);

        $response = $action === 'withdraw'
            ? $request->deleteJson('/api/books/999999')
            : $request->postJson("/api/books/999999/{$action}");

        $response->assertNotFound();
    }

    // ------------------------------------------------------------------
    // Pause
    // ------------------------------------------------------------------

    /** Pausing an available book: 200, it is paused and no longer in the catalogue. */
    public function test_pause_an_available_book(): void
    {
        $book = $this->ownBook('available');

        $this->act('pause', $book)
            ->assertOk()
            ->assertJsonPath('data.id', $book->id)
            ->assertJsonPath('data.status', 'paused');

        $this->assertStatus($book, 'paused');
        // Seen by a visitor: the catalogue doesn't list it any more
        // $this->assertNotContains($book->id, $this->getJson('/api/catalog')->json('data.*.id'));
        $this->assertNotContains($book->id, $this->catalogIds());
    }

    /** @return array<string, array{string}> */
    public static function notAvailable(): array
    {
        return [
            'locked' => ['locked'],
            'reserved' => ['reserved'],
            'delivered' => ['delivered'],
            'paused' => ['paused'],
            'hidden' => ['hidden'],
            'withdrawn' => ['withdrawn'],
        ];
    }

    /** Only an available book can be paused: from any other status, 409 INVALID_STATUS. */
    #[DataProvider('notAvailable')]
    public function test_pause_needs_an_available_book(string $status): void
    {
        $book = $this->ownBook($status);

        $this->act('pause', $book)
            ->assertConflict()
            ->assertJsonPath('code', 'INVALID_STATUS');

        $this->assertStatus($book, $status);
    }

    // ------------------------------------------------------------------
    // Resume
    // ------------------------------------------------------------------

    /** Resuming a paused book: 200, it is available again and back in the catalogue. */
    public function test_resume_a_paused_book(): void
    {
        $book = $this->ownBook('paused');

        $this->act('resume', $book)
            ->assertOk()
            ->assertJsonPath('data.status', 'available');

        $this->assertStatus($book, 'available');
        // $this->assertContains($book->id, $this->getJson('/api/catalog')->json('data.*.id'));
        $this->assertContains($book->id, $this->catalogIds());
    }

    /** @return array<string, array{string}> */
    public static function notPaused(): array
    {
        return [
            'available' => ['available'],
            'locked' => ['locked'],
            'reserved' => ['reserved'],
            'delivered' => ['delivered'],
            // Hidden by an admin: only the admin can restore it (#53), resuming doesn't
            'hidden' => ['hidden'],
            'withdrawn' => ['withdrawn'],
        ];
    }

    /** Only a paused book can be resumed: from any other status, 409 INVALID_STATUS. */
    #[DataProvider('notPaused')]
    public function test_resume_needs_a_paused_book(string $status): void
    {
        $book = $this->ownBook($status);

        $this->act('resume', $book)
            ->assertConflict()
            ->assertJsonPath('code', 'INVALID_STATUS');

        $this->assertStatus($book, $status);
    }

    // ------------------------------------------------------------------
    // Withdraw (DELETE)
    // ------------------------------------------------------------------

    /** @return array<string, array{string}> */
    public static function withdrawable(): array
    {
        return [
            'available' => ['available'],
            'locked' => ['locked'],
            'paused' => ['paused'],
            'hidden' => ['hidden'],
        ];
    }

    /** Withdrawing: 204, the status is withdrawn and the row is NOT deleted (offers and chats point to it). */
    #[DataProvider('withdrawable')]
    public function test_withdraw_keeps_the_row(string $status): void
    {
        $book = $this->ownBook($status);

        $this->act('withdraw', $book)->assertNoContent();

        $this->assertStatus($book, 'withdrawn');
        $this->assertDatabaseCount('books', 1);
    }

    /** A book promised in an accepted trade can't be withdrawn: 409 BOOK_RESERVED. */
    public function test_reserved_book_cannot_be_withdrawn(): void
    {
        $book = $this->ownBook('reserved');

        $this->act('withdraw', $book)
            ->assertConflict()
            ->assertJsonPath('code', 'BOOK_RESERVED');

        $this->assertStatus($book, 'reserved');
    }

    /** @return array<string, array{string}> */
    public static function alreadyGone(): array
    {
        return [
            'withdrawn' => ['withdrawn'],
            // Already handed over in a trade: it isn't the owner's to withdraw any more
            'delivered' => ['delivered'],
        ];
    }

    /** Withdrawing a book that is already withdrawn or delivered: 409 INVALID_STATUS. */
    #[DataProvider('alreadyGone')]
    public function test_withdrawn_or_delivered_book_cannot_be_withdrawn(string $status): void
    {
        $book = $this->ownBook($status);

        $this->act('withdraw', $book)
            ->assertConflict()
            ->assertJsonPath('code', 'INVALID_STATUS');

        $this->assertStatus($book, $status);
    }
}
