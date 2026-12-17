<?php

namespace Tests\Feature\Api\Offers;

use App\Models\Book;
use App\Models\Message;
use App\Models\Offer;
use App\Models\User;
use Database\Seeders\OfferStatusSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * POST /offers/{offer}/reject (#57, RF-21, CU-10).
 *
 * The owner rejects a pending request, or the requester rejects the counteroffer. The offer becomes rejected,
 * the book offered in it is available again (the requested one doesn't change), the chat gets the rejected card
 * and the other party the offer_rejected notification.
 * Anyone who isn't a party: 404. A party whose turn it isn't, or an admin: 403. Not open: 409 INVALID_STATUS.
 */
class RejectOfferTest extends TestCase
{
    use CreatesOffers;
    use RefreshDatabase;

    private User $mikel;

    private User $ane;

    private Book $wanted;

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

    private function assertNothingChanged(string $status = 'pending'): void
    {
        $this->assertOfferIs($this->offer, $status);
        $this->assertBookIs($this->mine, 'locked');
        $this->assertDatabaseCount('messages', 0);
        $this->assertDatabaseCount('notifications', 0);
    }

    /** The offer is now in counteroffer, offering $other instead of my first book (which is free again). */
    private function counteroffered(): Book
    {
        $other = Book::factory()->for($this->mikel)->status('locked')->create(['title' => 'Ficciones']);
        $this->mine->forceFill(['status' => 'available'])->save();
        $this->offer->forceFill([
            'offer_status_id' => $this->statusId('counteroffer'),
            'counteroffer_made' => true,
            'book_offered_id' => $other->id,
        ])->save();

        return $other;
    }

    // ------------------------------------------------------------------
    // Access
    // ------------------------------------------------------------------

    public function test_requires_a_token(): void
    {
        $this->postJson("/api/offers/{$this->offer->id}/reject")->assertUnauthorized();

        $this->assertNothingChanged();
    }

    /** The requester doesn't reject their own pending request (they cancel it, #65): 403. */
    public function test_the_requester_cannot_reject_a_pending_request(): void
    {
        $this->postAction($this->offer, 'reject', $this->mikel)->assertForbidden();

        $this->assertNothingChanged();
    }

    /** After the counteroffer it is the requester's turn: the owner can't reject it. */
    public function test_the_owner_cannot_reject_their_own_counteroffer(): void
    {
        $this->counteroffered();

        $this->postAction($this->offer, 'reject', $this->ane)->assertForbidden();

        $this->assertOfferIs($this->offer, 'counteroffer');
    }

    public function test_someone_else_gets_404(): void
    {
        $this->postAction($this->offer, 'reject', User::factory()->create())->assertNotFound();

        $this->assertNothingChanged();
    }

    public function test_an_admin_cannot_reject(): void
    {
        $this->postAction($this->offer, 'reject', User::factory()->admin()->create())->assertForbidden();

        $this->assertNothingChanged();
    }

    // ------------------------------------------------------------------
    // Rejected
    // ------------------------------------------------------------------

    /** 200, rejected and without an expiry date; my book is free again, the requested one doesn't change. */
    public function test_the_owner_rejects_a_pending_trade(): void
    {
        $this->postAction($this->offer, 'reject', $this->ane)
            ->assertOk()
            ->assertJsonPath('data.status', 'rejected')
            ->assertJsonPath('data.expires_at', null);

        $this->assertOfferIs($this->offer, 'rejected');
        $this->assertBookIs($this->mine, 'available');
        $this->assertBookIs($this->wanted, 'available');
    }

    public function test_the_owner_rejects_a_donation(): void
    {
        $gift = Book::factory()->for($this->ane)->donation()->create();
        $donation = $this->makeOffer($this->mikel, $gift, 'pending', 'donation');

        $this->postAction($donation, 'reject', $this->ane)->assertOk()->assertJsonPath('data.status', 'rejected');

        $this->assertBookIs($gift, 'available');
    }

    /** The chat gets the rejected card; the requester is notified, naming the owner and the book. */
    public function test_card_and_notification_when_the_owner_rejects(): void
    {
        $this->postAction($this->offer, 'reject', $this->ane)->assertOk();

        $card = Message::where('offer_id', $this->offer->id)->sole();
        $this->assertSame('rejected', $card->type);
        $this->assertNull($card->payload);
        $this->assertEquals($card->created_at, $this->offer->fresh()->owner_last_read_at);

        $notifications = $this->notificationsOf($this->mikel);
        $this->assertCount(1, $notifications);
        $this->assertSame('offer_rejected', $notifications[0]['type']);
        $this->assertSame('Ane ha rechazado tu solicitud de «Cien años de soledad».', $notifications[0]['text']);
        $this->assertCount(0, $this->notificationsOf($this->ane));
    }

    /** The requester rejects the counteroffer: the book the owner asked for is free again, and the owner is notified. */
    public function test_the_requester_rejects_the_counteroffer(): void
    {
        $other = $this->counteroffered();

        $this->postAction($this->offer, 'reject', $this->mikel)->assertOk()->assertJsonPath('data.status', 'rejected');

        $this->assertBookIs($other, 'available');
        $this->assertEquals(
            Message::where('offer_id', $this->offer->id)->sole()->created_at,
            $this->offer->fresh()->requester_last_read_at,
        );

        $notifications = $this->notificationsOf($this->ane);
        $this->assertCount(1, $notifications);
        $this->assertSame('offer_rejected', $notifications[0]['type']);
        $this->assertSame('Mikel ha rechazado tu contraoferta por «Cien años de soledad».', $notifications[0]['text']);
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

    #[DataProvider('closed')]
    public function test_a_closed_offer_cannot_be_rejected(string $status): void
    {
        $this->offer->forceFill(['offer_status_id' => $this->statusId($status)])->save();

        foreach ([$this->ane, $this->mikel] as $party) {
            $this->postAction($this->offer, 'reject', $party)
                ->assertConflict()
                ->assertJsonPath('code', 'INVALID_STATUS');
        }

        $this->assertNothingChanged($status);
    }
}
