<?php

namespace Tests\Feature\Api\Offers;

use App\Models\Book;
use App\Models\Offer;
use App\Models\User;
use Database\Seeders\OfferStatusSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * POST /offers/{offer}/cancel (#65, RF-24, CU-11): the requester withdraws a request that is still pending.
 *
 * The request becomes cancelled and my offered book goes back to available (it was locked by RN-07).
 * Like every status change (#57), the chat gets a `cancelled` card and the owner an `offer_cancelled`
 * notification.
 *
 * Only the requester (the owner rejects instead, #57; an admin only looks): 403. Someone who is not a party
 * can't see the offer: 404. Only from pending: anything else is 409 INVALID_STATUS.
 * Cancelling an accepted exchange is #63, which will widen this rule.
 */
class CancelOfferTest extends TestCase
{
    use CreatesOffers;
    use RefreshDatabase;

    private User $me;

    private User $owner;

    private Book $wanted;

    private Book $mine;

    private Offer $offer;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(OfferStatusSeeder::class);

        $this->me = User::factory()->create(['username' => 'Mikel']);
        $this->owner = User::factory()->create(['username' => 'Ane']);
        $this->wanted = Book::factory()->for($this->owner)->create(['title' => 'Cien años de soledad']);
        // Offered in a pending trade, so locked (RN-07)
        $this->mine = Book::factory()->for($this->me)->status('locked')->create(['title' => 'Rayuela']);
        $this->offer = $this->makeOffer($this->me, $this->wanted, 'pending', 'trade', $this->mine);
    }

    private function cancel(Offer|int $offer, ?User $user = null): TestResponse
    {
        $id = $offer instanceof Offer ? $offer->id : $offer;

        // Authentication necessary after each request because if not the guard keeps the user of the previous request
        $this->app['auth']->forgetGuards();

        return $this->withToken(($user ?? $this->me)->createToken('test')->plainTextToken)->postJson("/api/offers/{$id}/cancel");
    }

    private function assertOfferStatus(Offer $offer, string $status): void
    {
        $this->assertDatabaseHas('offers', ['id' => $offer->id, 'offer_status_id' => $this->statusId($status)]);
    }

    private function assertBookStatus(Book $book, string $status): void
    {
        $this->assertDatabaseHas('books', ['id' => $book->id, 'status' => $status]);
    }

    /** Nothing changed: still pending, my book still locked, no card, no notification. */
    private function assertNothingChanged(string $status = 'pending'): void
    {
        $this->assertOfferStatus($this->offer, $status);
        $this->assertBookStatus($this->mine, 'locked');
        $this->assertBookStatus($this->wanted, 'available');
        $this->assertDatabaseCount('messages', 0);
        $this->assertDatabaseCount('notifications', 0);
    }

    // ------------------------------------------------------------------
    // Access
    // ------------------------------------------------------------------

    /** Without a token, 401 and nothing changes. */
    public function test_requires_a_token(): void
    {
        $this->postJson("/api/offers/{$this->offer->id}/cancel")->assertUnauthorized();

        $this->assertNothingChanged();
    }

    /** The owner can't cancel someone else's request (they reject it, #57): 403. */
    public function test_the_owner_cannot_cancel(): void
    {
        $this->cancel($this->offer, $this->owner)->assertForbidden();

        $this->assertNothingChanged();
    }

    /** Someone who is not a party can't even see it: 404, as for GET /offers/{offer}. */
    public function test_someone_else_cannot_cancel(): void
    {
        $this->cancel($this->offer, User::factory()->create())->assertNotFound();

        $this->assertNothingChanged();
    }

    /** An admin can see every offer, but not act on it: 403. */
    public function test_an_admin_cannot_cancel(): void
    {
        $this->cancel($this->offer, User::factory()->admin()->create())->assertForbidden();

        $this->assertNothingChanged();
    }

    /** A missing offer is 404. */
    public function test_a_missing_offer_is_404(): void
    {
        $this->cancel(999999)->assertNotFound();
    }

    // ------------------------------------------------------------------
    // Cancelled
    // ------------------------------------------------------------------

    /** 200 with the whole Offer, now cancelled and without an expiry date; my book is available again. */
    public function test_the_requester_cancels_a_pending_trade(): void
    {
        $this->cancel($this->offer)
            ->assertOk()
            ->assertJsonPath('data.id', $this->offer->id)
            ->assertJsonPath('data.status', 'cancelled')
            ->assertJsonPath('data.offered_book.id', $this->mine->id)
            ->assertJsonPath('data.expires_at', null);

        $this->assertOfferStatus($this->offer, 'cancelled');
        $this->assertBookStatus($this->mine, 'available');
        // The requested book doesn't change
        $this->assertBookStatus($this->wanted, 'available');
    }

    /** A donation request: cancelled; there is no offered book, and the requested one doesn't change. */
    public function test_the_requester_cancels_a_pending_donation(): void
    {
        $gift = Book::factory()->for($this->owner)->donation()->create();
        $donation = $this->makeOffer($this->me, $gift, 'pending', 'donation');

        $this->cancel($donation)
            ->assertOk()
            ->assertJsonPath('data.status', 'cancelled')
            ->assertJsonPath('data.offered_book', null);

        $this->assertOfferStatus($donation, 'cancelled');
        $this->assertBookStatus($gift, 'available');
    }

    /** The chat gets the cancelled card, sent by the server (no sender). */
    public function test_the_chat_gets_the_cancelled_card(): void
    {
        $this->cancel($this->offer)->assertOk();

        $this->assertDatabaseHas('messages', [
            'offer_id' => $this->offer->id,
            'type' => 'cancelled',
            'user_sender_id' => null,
        ]);
        $this->assertDatabaseCount('messages', 1);
    }

    /** The owner is notified (offer_cancelled, naming me and their book); I am not. */
    public function test_the_owner_is_notified(): void
    {
        $this->cancel($this->offer)->assertOk();

        $notifications = $this->owner->notifications()->get();
        $this->assertCount(1, $notifications);
        $data = $notifications->first()->data;
        $this->assertSame('offer_cancelled', $data['type']);
        $this->assertStringContainsString('Mikel', $data['text']);
        $this->assertStringContainsString('Cien años de soledad', $data['text']);
        $this->assertSame(['resource' => 'offer', 'id' => $this->offer->id], $data['link']);
        $this->assertCount(0, $this->me->notifications()->get());
    }

    /** Once cancelled, I can ask for the same book again with the same offered book (nothing left blocked). */
    public function test_after_cancelling_i_can_ask_again(): void
    {
        $this->cancel($this->offer)->assertOk();

        // Authentication necessary after each request because if not the guard keeps the user of the previous request
        $this->app['auth']->forgetGuards();

        $this->withToken($this->me->createToken('test')->plainTextToken)
            ->postJson('/api/offers', [
                'type' => 'trade',
                'requested_book_id' => $this->wanted->id,
                'offered_book_id' => $this->mine->id,
            ])
            ->assertCreated();
    }

    // ------------------------------------------------------------------
    // Not pending
    // ------------------------------------------------------------------

    /** @return array<string, array{string}> */
    public static function notPending(): array
    {
        return [
            // After a counteroffer the requester accepts or rejects it (#57)
            'counteroffer' => ['counteroffer'],
            // #63 will allow cancelling an accepted exchange: this case changes then
            'accepted' => ['accepted'],
            'completed' => ['completed'],
            'rejected' => ['rejected'],
            'already cancelled' => ['cancelled'],
        ];
    }

    /** Only a pending request can be cancelled: anything else is 409 INVALID_STATUS, and nothing changes. */
    #[DataProvider('notPending')]
    public function test_only_a_pending_request_can_be_cancelled(string $status): void
    {
        $this->offer->forceFill(['offer_status_id' => $this->statusId($status)])->save();

        $this->cancel($this->offer)
            ->assertConflict()
            ->assertJsonPath('code', 'INVALID_STATUS');

        $this->assertNothingChanged($status);
    }
}
