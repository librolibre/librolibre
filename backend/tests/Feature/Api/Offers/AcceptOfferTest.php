<?php

namespace Tests\Feature\Api\Offers;

use App\Models\Book;
use App\Models\Message;
use App\Models\Offer;
use App\Models\User;
use Database\Seeders\OfferStatusSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

/**
 * POST /offers/{offer}/accept (#57, RF-21, CU-10; RN-06, RN-07, RN-08).
 *
 * The owner accepts a pending request, or the requester accepts the counteroffer. Both books become reserved,
 * every other open offer for one of them is rejected, and the trade where one of them was offered is cancelled;
 * the books those offers had locked are available again. Each closed offer gets its card (payload reason
 * book_reserved) and the person who didn't act is notified.
 *
 * Before accepting, it checks again that the exchange is still possible (409 BOOK_NOT_AVAILABLE).
 * Anyone who isn't a party: 404. A party whose turn it isn't, or an admin: 403. Not open: 409 INVALID_STATUS.
 */
class AcceptOfferTest extends TestCase
{
    use CreatesOffers;
    use RefreshDatabase;

    /** The requester */
    private User $mikel;

    /** The owner */
    private User $ane;

    /** Ane's book, requested by Mikel */
    private Book $wanted;

    /** Mikel's book, offered for it (locked, RN-07) */
    private Book $mine;

    private Offer $offer;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(OfferStatusSeeder::class);

        $this->mikel = User::factory()->create(['username' => 'Mikel']);
        $this->ane = User::factory()->create(['username' => 'Ane']);
        $this->wanted = Book::factory()->for($this->ane)->create(['title' => 'Cien años de soledad']);
        $this->mine = Book::factory()->for($this->mikel)->status('locked')->create(['title' => 'Rayuela']);
        $this->offer = $this->makeOffer($this->mikel, $this->wanted, 'pending', 'trade', $this->mine);
    }

    /** Nothing changed: still in $status, both books as they were, no card, no notification. */
    private function assertNothingChanged(string $status = 'pending'): void
    {
        $this->assertOfferIs($this->offer, $status);
        $this->assertBookIs($this->wanted, 'available');
        $this->assertBookIs($this->mine, 'locked');
        $this->assertDatabaseCount('messages', 0);
        $this->assertDatabaseCount('notifications', 0);
    }

    // ------------------------------------------------------------------
    // Access
    // ------------------------------------------------------------------

    public function test_requires_a_token(): void
    {
        $this->postJson("/api/offers/{$this->offer->id}/accept")->assertUnauthorized();

        $this->assertNothingChanged();
    }

    /** The requester can't accept their own pending request: it is the owner's turn. */
    public function test_the_requester_cannot_accept_a_pending_request(): void
    {
        $this->postAction($this->offer, 'accept', $this->mikel)->assertForbidden();

        $this->assertNothingChanged();
    }

    /** After the counteroffer it is the requester's turn: the owner can't accept it. */
    public function test_the_owner_cannot_accept_their_own_counteroffer(): void
    {
        $this->offer->forceFill(['offer_status_id' => $this->statusId('counteroffer'), 'counteroffer_made' => true])->save();

        $this->postAction($this->offer, 'accept', $this->ane)->assertForbidden();

        $this->assertNothingChanged('counteroffer');
    }

    public function test_someone_else_gets_404(): void
    {
        $this->postAction($this->offer, 'accept', User::factory()->create())->assertNotFound();

        $this->assertNothingChanged();
    }

    public function test_an_admin_cannot_accept(): void
    {
        $this->postAction($this->offer, 'accept', User::factory()->admin()->create())->assertForbidden();

        $this->assertNothingChanged();
    }

    public function test_a_missing_offer_is_404(): void
    {
        $this->postAction(999999, 'accept', $this->ane)->assertNotFound();
    }

    // ------------------------------------------------------------------
    // Accepted
    // ------------------------------------------------------------------

    /** 200 with the whole Offer, accepted and without an expiry date; both books reserved (RN-08). */
    public function test_the_owner_accepts_a_pending_trade(): void
    {
        $this->postAction($this->offer, 'accept', $this->ane)
            ->assertOk()
            ->assertJsonPath('data.id', $this->offer->id)
            ->assertJsonPath('data.status', 'accepted')
            ->assertJsonPath('data.expires_at', null)
            ->assertJsonPath('data.unread_messages', 0);

        $this->assertOfferIs($this->offer, 'accepted');
        $this->assertBookIs($this->wanted, 'reserved');
        $this->assertBookIs($this->mine, 'reserved');
    }

    /** A donation (#61): only the requested book is reserved. */
    public function test_the_owner_accepts_a_donation(): void
    {
        $gift = Book::factory()->for($this->ane)->donation()->create();
        $donation = $this->makeOffer($this->mikel, $gift, 'pending', 'donation');

        $this->postAction($donation, 'accept', $this->ane)
            ->assertOk()
            ->assertJsonPath('data.status', 'accepted')
            ->assertJsonPath('data.offered_book', null);

        $this->assertBookIs($gift, 'reserved');
    }

    /** After a counteroffer, the requester accepts it: the book the owner asked for is reserved too. */
    public function test_the_requester_accepts_the_counteroffer(): void
    {
        $other = Book::factory()->for($this->mikel)->status('locked')->create(['title' => 'Ficciones']);
        $this->mine->forceFill(['status' => 'available'])->save();
        $this->offer->forceFill([
            'offer_status_id' => $this->statusId('counteroffer'),
            'counteroffer_made' => true,
            'book_offered_id' => $other->id,
        ])->save();

        $this->postAction($this->offer, 'accept', $this->mikel)
            ->assertOk()
            ->assertJsonPath('data.status', 'accepted')
            ->assertJsonPath('data.offered_book.id', $other->id);

        $this->assertBookIs($this->wanted, 'reserved');
        $this->assertBookIs($other, 'reserved');
        // The book that was offered first had already been freed by the counteroffer
        $this->assertBookIs($this->mine, 'available');

        $this->assertSame('offer_accepted', $this->notificationsOf($this->ane)[0]['type']);
        $this->assertStringContainsString('Mikel ha aceptado tu contraoferta', $this->notificationsOf($this->ane)[0]['text']);
        $this->assertCount(0, $this->notificationsOf($this->mikel));
    }

    /** The chat gets the accepted card, sent by the server; whoever accepted has already seen it. */
    public function test_the_chat_gets_the_accepted_card(): void
    {
        $this->postAction($this->offer, 'accept', $this->ane)->assertOk();

        $card = Message::where('offer_id', $this->offer->id)->sole();
        $this->assertSame('accepted', $card->type);
        $this->assertNull($card->user_sender_id);
        $this->assertEquals($card->created_at, $this->offer->fresh()->owner_last_read_at);
    }

    /** The requester is notified (offer_accepted, naming the owner and the book); the owner is not. */
    public function test_the_requester_is_notified(): void
    {
        $this->postAction($this->offer, 'accept', $this->ane)->assertOk();

        $notifications = $this->notificationsOf($this->mikel);
        $this->assertCount(1, $notifications);
        $this->assertSame('offer_accepted', $notifications[0]['type']);
        $this->assertSame('Ane ha aceptado tu solicitud de «Cien años de soledad».', $notifications[0]['text']);
        $this->assertSame(['resource' => 'offer', 'id' => $this->offer->id], $notifications[0]['link']);
        $this->assertCount(0, $this->notificationsOf($this->ane));
    }

    // ------------------------------------------------------------------
    // What else accepting closes (RN-06, RN-07)
    // ------------------------------------------------------------------

    /**
     * RN-06: the other open requests for Ane's book (pending or counteroffer) are rejected; the books they
     * offered are free again; each gets a rejected card and its requester is notified.
     */
    public function test_other_requests_for_the_requested_book_are_rejected(): void
    {
        $luis = User::factory()->create(['username' => 'Luis']);
        $marta = User::factory()->create(['username' => 'Marta']);
        $luisBook = Book::factory()->for($luis)->status('locked')->create();
        $martaBook = Book::factory()->for($marta)->status('locked')->create();
        $fromLuis = $this->makeOffer($luis, $this->wanted, 'pending', 'trade', $luisBook);
        $fromMarta = $this->makeOffer($marta, $this->wanted, 'counteroffer', 'trade', $martaBook, ['counteroffer_made' => true]);

        $this->postAction($this->offer, 'accept', $this->ane)->assertOk();

        foreach ([[$fromLuis, $luisBook, $luis], [$fromMarta, $martaBook, $marta]] as [$offer, $book, $requester]) {
            $this->assertOfferIs($offer, 'rejected');
            $this->assertBookIs($book, 'available');
            $card = Message::where('offer_id', $offer->id)->sole();
            $this->assertSame('rejected', $card->type);
            $this->assertSame(['reason' => 'book_reserved'], $card->payload);
            $this->assertSame('offer_rejected', $this->notificationsOf($requester)[0]['type']);
            $this->assertSame(
                '«Cien años de soledad» ya está reservado en otro intercambio, así que tu solicitud se ha cerrado.',
                $this->notificationsOf($requester)[0]['text'],
            );
        }
    }

    /** RN-06 for the other book too: requests for the book Mikel offered (locked, but requestable) are rejected. */
    public function test_requests_for_the_offered_book_are_rejected(): void
    {
        $luis = User::factory()->create();
        $luisDonation = $this->makeOffer($luis, $this->mine, 'pending', 'donation');

        $this->postAction($this->offer, 'accept', $this->ane)->assertOk();

        $this->assertOfferIs($luisDonation, 'rejected');
        $this->assertSame('offer_rejected', $this->notificationsOf($luis)[0]['type']);
    }

    public function test_someone_who_gets_the_book_is_not_told_their_other_request_was_rejected(): void
    {
        $duplicate = $this->makeOffer($this->ane, $this->mine);

        $this->postAction($this->offer, 'accept', $this->ane)->assertOk();

        $this->assertSame('rejected', $duplicate->fresh()->status->code);
        $this->assertDatabaseHas('messages', ['offer_id' => $duplicate->id, 'type' => 'rejected']);
        $this->assertCount(0, $this->notificationsOf($this->ane));
    }

    /**
     * RN-07, the Ana/Luis/Marta case: Ane had offered her book to Luis for one of his. Mikel's request for it is
     * accepted, so that trade is cancelled and Luis, who didn't act, is notified. The book stays reserved.
     */
    public function test_the_trade_where_the_requested_book_was_offered_is_cancelled(): void
    {
        $luis = User::factory()->create(['username' => 'Luis']);
        $luisBook = Book::factory()->for($luis)->create(['title' => 'Patria']);
        $this->wanted->forceFill(['status' => 'locked'])->save();
        $aneToLuis = $this->makeOffer($this->ane, $luisBook, 'pending', 'trade', $this->wanted);

        $this->postAction($this->offer, 'accept', $this->ane)->assertOk();

        $this->assertOfferIs($aneToLuis, 'cancelled');
        $this->assertBookIs($this->wanted, 'reserved');
        $this->assertBookIs($luisBook, 'available');
        $card = Message::where('offer_id', $aneToLuis->id)->sole();
        $this->assertSame('cancelled', $card->type);
        $this->assertSame(['reason' => 'book_reserved'], $card->payload);

        $notifications = $this->notificationsOf($luis);
        $this->assertCount(1, $notifications);
        $this->assertSame('offer_cancelled', $notifications[0]['type']);
        $this->assertSame(
            'Ane ya ha reservado «Cien años de soledad» en otro intercambio, así que su solicitud de «Patria» se ha cancelado.',
            $notifications[0]['text'],
        );
    }

    /** RN-07: Mikel had offered the same book in other trades. They are cancelled, and he is told once, not once per trade. */
    public function test_the_other_trades_with_the_offered_book_are_cancelled(): void
    {
        $luis = User::factory()->create(['username' => 'Luis']);
        $toLuis = $this->makeOffer($this->mikel, Book::factory()->for($luis)->create(['title' => 'Patria']), 'pending', 'trade', $this->mine);
        $toAne = $this->makeOffer($this->mikel, Book::factory()->for($this->ane)->create(), 'pending', 'trade', $this->mine);

        $this->postAction($this->offer, 'accept', $this->ane)->assertOk();

        $this->assertOfferIs($toLuis, 'cancelled');
        $this->assertOfferIs($toAne, 'cancelled');
        $this->assertBookIs($this->mine, 'reserved');
        $this->assertCount(1, $this->notificationsOf($luis));
        // Ane is getting the book: nothing to tell her
        $this->assertCount(0, $this->notificationsOf($this->ane));
        $this->assertEqualsCanonicalizing([
            'Ane ha aceptado tu solicitud de «Cien años de soledad».',
            '«Rayuela» ya está reservado, así que se han cancelado tus otras 2 ofertas con este libro.',
        ], array_column($this->notificationsOf($this->mikel), 'text'));
    }

    /** Offers already closed, and open ones for other books, don't change. */
    public function test_other_offers_do_not_change(): void
    {
        $luis = User::factory()->create();
        $closed = $this->makeOffer($luis, $this->wanted, 'rejected');
        $elsewhere = $this->makeOffer($luis, Book::factory()->for($this->ane)->create());

        $this->postAction($this->offer, 'accept', $this->ane)->assertOk();

        $this->assertOfferIs($closed, 'rejected');
        $this->assertOfferIs($elsewhere, 'pending');
        $this->assertDatabaseMissing('messages', ['offer_id' => $closed->id]);
        $this->assertDatabaseMissing('messages', ['offer_id' => $elsewhere->id]);
    }

    // ------------------------------------------------------------------
    // Still possible? (checked again at accept)
    // ------------------------------------------------------------------

    /** @return array<string, array{string}> */
    public static function requestedNoLongerAvailable(): array
    {
        return [
            'paused' => ['paused'],
            'hidden' => ['hidden'],
            'withdrawn' => ['withdrawn'],
            'reserved' => ['reserved'],
        ];
    }

    /** The requested book changed since the request: 409 BOOK_NOT_AVAILABLE and nothing changes. */
    #[DataProvider('requestedNoLongerAvailable')]
    public function test_the_requested_book_must_still_be_available(string $status): void
    {
        $this->wanted->forceFill(['status' => $status])->save();

        $this->postAction($this->offer, 'accept', $this->ane)
            ->assertConflict()
            ->assertJsonPath('code', 'BOOK_NOT_AVAILABLE');

        $this->assertOfferIs($this->offer, 'pending');
        $this->assertBookIs($this->wanted, $status);
        $this->assertDatabaseCount('messages', 0);
    }

    /** The offered book must still be locked by this offer (an admin may have hidden it, for example). */
    public function test_the_offered_book_must_still_be_locked(): void
    {
        $this->mine->forceFill(['status' => 'hidden'])->save();

        $this->postAction($this->offer, 'accept', $this->ane)
            ->assertConflict()
            ->assertJsonPath('code', 'BOOK_NOT_AVAILABLE');

        $this->assertOfferIs($this->offer, 'pending');
    }

    /** The requester was suspended meanwhile: the exchange is no longer possible. */
    public function test_the_requester_must_still_be_active(): void
    {
        $this->mikel->forceFill(['status' => 'suspended'])->save();

        $this->postAction($this->offer, 'accept', $this->ane)
            ->assertConflict()
            ->assertJsonPath('code', 'BOOK_NOT_AVAILABLE');

        $this->assertNothingChanged();
    }

    // ------------------------------------------------------------------
    // Not open
    // ------------------------------------------------------------------

    /** @return array<string, array{string}> */
    public static function closed(): array
    {
        return [
            'accepted' => ['accepted'],
            'completed' => ['completed'],
            'rejected' => ['rejected'],
            'cancelled' => ['cancelled'],
        ];
    }

    /** Once closed nobody can accept it: 409 INVALID_STATUS (for either party), and nothing changes. */
    #[DataProvider('closed')]
    public function test_a_closed_offer_cannot_be_accepted(string $status): void
    {
        $this->offer->forceFill(['offer_status_id' => $this->statusId($status)])->save();

        foreach ([$this->ane, $this->mikel] as $party) {
            $this->postAction($this->offer, 'accept', $party)
                ->assertConflict()
                ->assertJsonPath('code', 'INVALID_STATUS');
        }

        $this->assertNothingChanged($status);
    }

    // ------------------------------------------------------------------
    // All or nothing
    // ------------------------------------------------------------------

    /** If something fails half-way (here, writing the card), nothing is saved: not the books, not the other offers. */
    public function test_nothing_is_saved_if_something_fails(): void
    {
        $luis = User::factory()->create();
        $luisBook = Book::factory()->for($luis)->status('locked')->create();
        $fromLuis = $this->makeOffer($luis, $this->wanted, 'pending', 'trade', $luisBook);

        Message::creating(function (Message $message) {
            if ($message->type === 'accepted') {
                throw new RuntimeException('Fallo simulado');
            }
        });

        $this->withoutExceptionHandling();
        try {
            $this->postAction($this->offer, 'accept', $this->ane);
            $this->fail('Expected the simulated failure');
        } catch (RuntimeException $e) {
            $this->assertSame('Fallo simulado', $e->getMessage());
        }

        $this->assertNothingChanged();
        $this->assertOfferIs($fromLuis, 'pending');
        $this->assertBookIs($luisBook, 'locked');
    }
}
