<?php

namespace Tests\Feature\Api\Offers;

use App\Models\Book;
use App\Models\Message;
use App\Models\Offer;
use App\Models\User;
use Database\Seeders\OfferStatusSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * POST /offers/{offer}/counteroffer (#57, RN-09).
 *
 * The owner of the requested book asks for another available book of the requester instead of the one offered.
 * Only in a pending trade and only once. The old book is free again, the new one is locked, the offer becomes
 * counteroffer and the 3 days start again (RN-10). The chat gets the counteroffer card (with both book ids)
 * and the requester the counteroffer_received notification.
 *
 * Only the owner: the requester gets 403, an admin 403, anyone else 404.
 * The book must be the requester's and a different one (422), available (409 BOOK_NOT_AVAILABLE) and in fewer than
 * 10 open offers (409 OFFER_LIMIT_REACHED).
 */
class CounterofferTest extends TestCase
{
    use CreatesOffers;
    use RefreshDatabase;

    private User $mikel;

    private User $ane;

    private Book $wanted;

    private Book $mine;

    /** Another book of Mikel's, the one Ane asks for */
    private Book $other;

    private Offer $offer;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(OfferStatusSeeder::class);

        $this->mikel = User::factory()->create(['username' => 'Mikel']);
        $this->ane = User::factory()->create(['username' => 'Ane']);
        $this->wanted = Book::factory()->for($this->ane)->create(['title' => 'Cien años de soledad']);
        $this->mine = Book::factory()->for($this->mikel)->status('locked')->create(['title' => 'Rayuela']);
        $this->other = Book::factory()->for($this->mikel)->create(['title' => 'Ficciones']);
        $this->offer = $this->makeOffer($this->mikel, $this->wanted, 'pending', 'trade', $this->mine);
    }

    private function counteroffer(?User $user = null, ?int $bookId = null): TestResponse
    {
        return $this->postAction($this->offer, 'counteroffer', $user ?? $this->ane, ['offered_book_id' => $bookId ?? $this->other->id]);
    }

    private function assertNothingChanged(string $status = 'pending'): void
    {
        $this->assertOfferIs($this->offer, $status);
        $this->assertDatabaseHas('offers', ['id' => $this->offer->id, 'book_offered_id' => $this->mine->id]);
        $this->assertBookIs($this->mine, 'locked');
        $this->assertDatabaseCount('messages', 0);
        $this->assertDatabaseCount('notifications', 0);
    }

    // ------------------------------------------------------------------
    // Access
    // ------------------------------------------------------------------

    public function test_requires_a_token(): void
    {
        $this->postJson("/api/offers/{$this->offer->id}/counteroffer", ['offered_book_id' => $this->other->id])->assertUnauthorized();

        $this->assertNothingChanged();
    }

    /** The requester never counteroffers (RN-09: they only accept or reject). */
    public function test_the_requester_cannot_counteroffer(): void
    {
        $this->counteroffer($this->mikel)->assertForbidden();

        $this->assertNothingChanged();
    }

    public function test_someone_else_gets_404(): void
    {
        $this->counteroffer(User::factory()->create())->assertNotFound();

        $this->assertNothingChanged();
    }

    public function test_an_admin_cannot_counteroffer(): void
    {
        $this->counteroffer(User::factory()->admin()->create())->assertForbidden();

        $this->assertNothingChanged();
    }

    // ------------------------------------------------------------------
    // Counteroffer made
    // ------------------------------------------------------------------

    /** 200: the other book is now the offered one; the first is free again, the new one locked. */
    public function test_the_owner_asks_for_another_book(): void
    {
        $this->counteroffer()
            ->assertOk()
            ->assertJsonPath('data.status', 'counteroffer')
            ->assertJsonPath('data.offered_book.id', $this->other->id)
            ->assertJsonPath('data.counteroffer_made', true);

        $this->assertOfferIs($this->offer, 'counteroffer');
        $this->assertBookIs($this->mine, 'available');
        $this->assertBookIs($this->other, 'locked');
        $this->assertBookIs($this->wanted, 'available');
    }

    /** RN-10: the 3 days start again from the counteroffer. */
    public function test_the_expiry_date_starts_again(): void
    {
        $this->travel(2)->days();

        $this->counteroffer()->assertOk();

        $this->assertEquals(now()->addDays(3)->startOfSecond(), $this->offer->fresh()->expires_at->startOfSecond());
    }

    /** The chat gets the counteroffer card with both books; the owner has already seen it. */
    public function test_the_chat_gets_the_counteroffer_card(): void
    {
        $this->counteroffer()->assertOk();

        $card = Message::where('offer_id', $this->offer->id)->sole();
        $this->assertSame('counteroffer', $card->type);
        $this->assertNull($card->user_sender_id);
        // assertEquals: jsonb keeps its own key order
        $this->assertEquals(['previous_offered_book_id' => $this->mine->id, 'offered_book_id' => $this->other->id], $card->payload);
        $this->assertEquals($card->created_at, $this->offer->fresh()->owner_last_read_at);
    }

    /** The requester is notified, naming both books. */
    public function test_the_requester_is_notified(): void
    {
        $this->counteroffer()->assertOk();

        $notifications = $this->notificationsOf($this->mikel);
        $this->assertCount(1, $notifications);
        $this->assertSame('counteroffer_received', $notifications[0]['type']);
        $this->assertSame('Ane te propone «Ficciones» en lugar de «Rayuela» a cambio de «Cien años de soledad».', $notifications[0]['text']);
        $this->assertCount(0, $this->notificationsOf($this->ane));
    }

    // ------------------------------------------------------------------
    // Only once, only in a pending trade
    // ------------------------------------------------------------------

    /** RN-09: a second counteroffer is 409 COUNTEROFFER_ALREADY_MADE. */
    public function test_only_one_counteroffer(): void
    {
        $this->counteroffer()->assertOk();
        $third = Book::factory()->for($this->mikel)->create();

        $this->counteroffer(bookId: $third->id)
            ->assertConflict()
            ->assertJsonPath('code', 'COUNTEROFFER_ALREADY_MADE');

        $this->assertBookIs($third, 'available');
        $this->assertBookIs($this->other, 'locked');
    }

    /** A donation request has nothing to swap: 409 INVALID_STATUS. */
    public function test_not_in_a_donation(): void
    {
        $gift = Book::factory()->for($this->ane)->donation()->create();
        $donation = $this->makeOffer($this->mikel, $gift, 'pending', 'donation');

        $this->postAction($donation, 'counteroffer', $this->ane, ['offered_book_id' => $this->other->id])
            ->assertConflict()
            ->assertJsonPath('code', 'INVALID_STATUS');

        $this->assertBookIs($this->other, 'available');
    }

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
    public function test_a_closed_offer_cannot_be_counteroffered(string $status): void
    {
        $this->offer->forceFill(['offer_status_id' => $this->statusId($status)])->save();

        $this->counteroffer()
            ->assertConflict()
            ->assertJsonPath('code', 'INVALID_STATUS');

        $this->assertNothingChanged($status);
    }

    // ------------------------------------------------------------------
    // The new book
    // ------------------------------------------------------------------

    /** @return array<string, array{string}> */
    public static function invalidBooks(): array
    {
        return [
            'missing' => ['missing'],
            'not a number' => ['text'],
            'a book of the owner' => ['owner'],
            'a book of someone else' => ['someone'],
            'the same book' => ['same'],
            'a book that does not exist' => ['unknown'],
        ];
    }

    /** It must be another book of the requester: anything else is 422 on offered_book_id. */
    #[DataProvider('invalidBooks')]
    public function test_the_book_must_be_another_of_the_requester(string $case): void
    {
        $body = match ($case) {
            'missing' => [],
            'text' => ['offered_book_id' => 'abc'],
            'owner' => ['offered_book_id' => Book::factory()->for($this->ane)->create()->id],
            'someone' => ['offered_book_id' => Book::factory()->create()->id],
            'same' => ['offered_book_id' => $this->mine->id],
            'unknown' => ['offered_book_id' => 999999],
        };

        $this->postAction($this->offer, 'counteroffer', $this->ane, $body)
            ->assertUnprocessable()
            ->assertJsonValidationErrors('offered_book_id');

        $this->assertNothingChanged();
    }

    /** Already offered in 10 open offers: 409 OFFER_LIMIT_REACHED. With 9, it can still be asked for. */
    public function test_the_book_cannot_be_in_ten_open_offers(): void
    {
        $this->other->forceFill(['status' => 'locked'])->save();
        $open = Offer::factory()->count(10)->create([
            'requester_id' => $this->mikel->id,
            'book_offered_id' => $this->other->id,
            'offer_status_id' => $this->statusId('pending'),
        ]);

        $this->counteroffer()
            ->assertConflict()
            ->assertJsonPath('code', 'OFFER_LIMIT_REACHED');
        $this->assertNothingChanged();

        $open->first()->forceFill(['offer_status_id' => $this->statusId('cancelled')])->save();
        $this->counteroffer()->assertOk();
    }

    /** @return array<string, array{string}> */
    public static function notAvailable(): array
    {
        return [
            'paused' => ['paused'],
            'reserved' => ['reserved'],
            'hidden' => ['hidden'],
            'withdrawn' => ['withdrawn'],
            'delivered' => ['delivered'],
        ];
    }

    /** Any other status that isn't available: 409 BOOK_NOT_AVAILABLE. */
    #[DataProvider('notAvailable')]
    public function test_the_book_must_be_available(string $status): void
    {
        $this->other->forceFill(['status' => $status])->save();

        $this->counteroffer()
            ->assertConflict()
            ->assertJsonPath('code', 'BOOK_NOT_AVAILABLE');

        $this->assertNothingChanged();
    }
}
