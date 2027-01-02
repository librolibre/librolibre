<?php

namespace Tests\Feature\Api\Offers;

use App\Exceptions\BusinessRuleException;
use App\Models\Book;
use App\Models\Offer;
use App\Models\OfferStatus;
use App\Models\User;
use App\Services\OfferService;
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
 * can't see the offer: 404. Once accepted, either party can cancel the exchange until it is completed (#63).
 * Anything else is 409 INVALID_STATUS.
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

    /** RN-07: my book is in two offers, so it stays locked until the last one is cancelled. */
    public function test_the_book_stays_locked_while_it_is_in_another_offer(): void
    {
        $another = Offer::factory()->create([
            'requester_id' => $this->me->id,
            'book_offered_id' => $this->mine->id,
            'offer_status_id' => OfferStatus::where('code', 'pending')->value('id'),
        ]);

        $this->cancel($this->offer)->assertOk();
        $this->assertBookStatus($this->mine, 'locked');

        $this->cancel($another)->assertOk();
        $this->assertBookStatus($this->mine, 'available');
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
    // Not pending nor accepted
    // ------------------------------------------------------------------

    /** @return array<string, array{string}> */
    public static function notPending(): array
    {
        return [
            // After a counteroffer the requester accepts or rejects it (#57)
            'counteroffer' => ['counteroffer'],
            'completed' => ['completed'],
            'rejected' => ['rejected'],
            'already cancelled' => ['cancelled'],
        ];
    }

    /** Anything but a pending request or an accepted exchange is 409 INVALID_STATUS, and nothing changes. */
    #[DataProvider('notPending')]
    public function test_other_statuses_cannot_be_cancelled(string $status): void
    {
        $this->offer->forceFill(['offer_status_id' => $this->statusId($status)])->save();

        $this->cancel($this->offer)
            ->assertConflict()
            ->assertJsonPath('code', 'INVALID_STATUS');

        $this->assertNothingChanged($status);
    }

    // ------------------------------------------------------------------
    // An accepted exchange (#63)
    // ------------------------------------------------------------------

    /** Either party, even after one has confirmed the delivery: both books are available again and the other is told. */
    #[DataProvider('parties')]
    public function test_either_party_cancels_an_accepted_exchange(string $who, ?string $confirmed): void
    {
        $this->accepted($confirmed === null ? [] : [$confirmed => now()]);
        [$actor, $other] = $who === 'requester' ? [$this->me, $this->owner] : [$this->owner, $this->me];

        $this->cancel($this->offer, $actor)->assertOk()->assertJsonPath('data.status', 'cancelled')->assertJsonPath('data.chat_read_only', true);

        $this->assertOfferStatus($this->offer, 'cancelled');
        $this->assertBookStatus($this->mine, 'available');
        $this->assertBookStatus($this->wanted, 'available');
        $this->assertDatabaseHas('messages', ['offer_id' => $this->offer->id, 'type' => 'cancelled', 'payload' => null]);
        $this->assertSame([$actor->username.' ha cancelado el intercambio de «Cien años de soledad».'], array_column($this->notificationsOf($other), 'text'));
        $this->assertSame([], $this->notificationsOf($actor));
    }

    public static function parties(): array
    {
        return [
            'requester' => ['requester', null],
            'owner' => ['owner', null],
            'after the owner confirmed' => ['requester', 'owner_confirmed_at'],
        ];
    }

    /** A book an admin has hidden meanwhile stays hidden: cancelling doesn't publish it again. */
    public function test_a_hidden_book_stays_hidden(): void
    {
        $this->accepted();
        $this->wanted->forceFill(['status' => 'hidden'])->save();

        $this->cancel($this->offer)->assertOk();

        $this->assertBookStatus($this->wanted, 'hidden');
        $this->assertBookStatus($this->mine, 'available');
    }

    /** The owner accepts just as I withdraw my request: I get 409, I don't cancel an exchange without knowing. */
    public function test_withdrawing_a_request_that_was_just_accepted_gets_409(): void
    {
        $seenAsPending = $this->offer->load('status');
        $this->accepted();

        try {
            app(OfferService::class)->cancel($seenAsPending, $this->me);
            $this->fail('Expected INVALID_STATUS.');
        } catch (BusinessRuleException $e) {
            $this->assertSame('INVALID_STATUS', $e->errorCode);
        }

        $this->assertOfferStatus($this->offer, 'accepted');
        $this->assertBookStatus($this->wanted, 'reserved');
    }

    /** @param  array<string, mixed>  $attributes */
    private function accepted(array $attributes = []): void
    {
        Offer::findOrFail($this->offer->id)->forceFill(['offer_status_id' => $this->statusId('accepted'), ...$attributes])->save();
        Book::whereKey([$this->mine->id, $this->wanted->id])->update(['status' => 'reserved']);
    }
}
