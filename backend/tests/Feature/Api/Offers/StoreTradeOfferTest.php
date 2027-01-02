<?php

namespace Tests\Feature\Api\Offers;

use App\Models\Book;
use App\Models\Offer;
use App\Models\OfferStatus;
use App\Models\User;
use Database\Seeders\OfferStatusSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * POST /offers with type: trade (#55, RF-20, CU-07): I offer one of my books for someone else's.
 *
 * The request is created as pending, my offered book becomes locked (RN-07: it can be offered in up to 10 open
 * trades, and it can still be requested), the owner gets a notification and the chat starts with the
 * offer_created card. The optional message stays in offers.message (the card shows it).
 *
 * Order of the checks: 401 → 422 (the form) → 409, in this order: OWN_BOOK → USER_BLOCKED →
 * requested book not available → OFFER_ALREADY_PENDING → offered book not available / OFFER_LIMIT_REACHED.
 */
class StoreTradeOfferTest extends TestCase
{
    use RefreshDatabase;

    private User $me;

    private User $owner;

    private Book $wanted;

    private Book $mine;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(OfferStatusSeeder::class);

        $this->me = User::factory()->create(['username' => 'Mikel']);
        $this->owner = User::factory()->create(['username' => 'Ane']);
        $this->wanted = Book::factory()->for($this->owner)->create(['title' => 'Cien años de soledad']);
        $this->mine = Book::factory()->for($this->me)->create(['title' => 'Rayuela']);
    }

    /**
     * A valid trade body. $changes replaces or adds fields.
     *
     * @param  array<string, mixed>  $changes
     * @return array<string, mixed>
     */
    private function trade(array $changes = []): array
    {
        return array_merge([
            'type' => 'trade',
            'requested_book_id' => $this->wanted->id,
            'offered_book_id' => $this->mine->id,
        ], $changes);
    }

    /** @param  array<string, mixed>  $body */
    private function propose(array $body, ?User $user = null): TestResponse
    {
        return $this->withToken(($user ?? $this->me)->createToken('test')->plainTextToken)->postJson('/api/offers', $body);
    }

    private function statusId(string $code): int
    {
        return OfferStatus::where('code', $code)->value('id');
    }

    private function assertBookStatus(Book $book, string $status): void
    {
        $this->assertDatabaseHas('books', ['id' => $book->id, 'status' => $status]);
    }

    /** No request, no message, no notification, and both books as they were. */
    private function assertNothingCreated(string $wantedStatus = 'available', string $mineStatus = 'available'): void
    {
        $this->assertDatabaseCount('offers', 0);
        $this->assertDatabaseCount('messages', 0);
        $this->assertDatabaseCount('notifications', 0);
        $this->assertBookStatus($this->wanted, $wantedStatus);
        $this->assertBookStatus($this->mine, $mineStatus);
    }

    // ------------------------------------------------------------------
    // Access
    // ------------------------------------------------------------------

    /** Without a token, 401 and nothing is created. */
    public function test_requires_a_token(): void
    {
        $this->postJson('/api/offers', $this->trade())->assertUnauthorized();

        $this->assertNothingCreated();
    }

    // ------------------------------------------------------------------
    // Created
    // ------------------------------------------------------------------

    /** 201 with the whole Offer of the contract: pending, both books, both people, and nothing done yet. */
    public function test_propose_a_trade(): void
    {
        $response = $this->propose($this->trade(['message' => 'Hola, me encantaría leerlo.']));

        $response->assertCreated()
            ->assertJsonPath('data.type', 'trade')
            ->assertJsonPath('data.status', 'pending')
            ->assertJsonPath('data.requested_book.id', $this->wanted->id)
            ->assertJsonPath('data.requested_book.title', 'Cien años de soledad')
            ->assertJsonPath('data.offered_book.id', $this->mine->id)
            ->assertJsonPath('data.requester.id', $this->me->id)
            ->assertJsonPath('data.requester.username', 'Mikel')
            ->assertJsonPath('data.owner.id', $this->owner->id)
            ->assertJsonPath('data.owner.username', 'Ane')
            ->assertJsonPath('data.message', 'Hola, me encantaría leerlo.')
            ->assertJsonPath('data.counteroffer_made', false)
            ->assertJsonPath('data.delivery_confirmed_by_me', false)
            ->assertJsonPath('data.delivery_confirmed_by_other', false)
            ->assertJsonPath('data.chat_read_only', false)
            ->assertJsonPath('data.can_rate', false)
            // I created it: nothing unread for me (the card is for the owner)
            ->assertJsonPath('data.unread_messages', 0);
        $this->assertArrayHasKey('photo_url', $response->json('data.requester'));

        $this->assertDatabaseHas('offers', [
            'id' => $response->json('data.id'),
            'type' => 'trade',
            'requester_id' => $this->me->id,
            'book_requested_id' => $this->wanted->id,
            'book_offered_id' => $this->mine->id,
            'offer_status_id' => $this->statusId('pending'),
            'message' => 'Hola, me encantaría leerlo.',
        ]);
    }

    /** An unanswered request expires 3 days after it was created (RN-10; the expiry itself is #57). */
    public function test_expires_three_days_after_creation(): void
    {
        // expires_at y created_at salen de dos now() distintos; con el reloj parado no pueden caer en segundos distintos - Laurence
        $this->freezeSecond();

        $response = $this->propose($this->trade())->assertCreated();

        $created = Carbon::parse($response->json('data.created_at'));
        $this->assertTrue(Carbon::parse($response->json('data.expires_at'))->equalTo($created->copy()->addDays(3)));
    }

    /** RN-07: my offered book becomes locked; the requested book doesn't change. */
    public function test_the_offered_book_becomes_locked(): void
    {
        $this->propose($this->trade())->assertCreated();

        $this->assertBookStatus($this->mine, 'locked');
        $this->assertBookStatus($this->wanted, 'available');
    }

    /** The chat starts with the offer_created card, sent by the server (no sender). The message is not repeated. */
    public function test_the_chat_starts_with_the_offer_created_card(): void
    {
        $id = $this->propose($this->trade(['message' => 'Hola.']))->assertCreated()->json('data.id');

        $this->assertDatabaseCount('messages', 1);
        $this->assertDatabaseHas('messages', [
            'offer_id' => $id,
            'type' => 'offer_created',
            'user_sender_id' => null,
        ]);
    }

    /** The card is unread for the owner and read for me; the owner sees 1 unread message. */
    public function test_the_card_is_unread_only_for_the_owner(): void
    {
        $id = $this->propose($this->trade())->assertCreated()->json('data.id');

        $offer = Offer::findOrFail($id);
        $this->assertNotNull($offer->requester_last_read_at);
        $this->assertNull($offer->owner_last_read_at);
    }

    /** The owner gets an offer_received notification that names me and both books, and leads to the request. */
    public function test_the_owner_is_notified(): void
    {
        $id = $this->propose($this->trade())->assertCreated()->json('data.id');

        $notifications = $this->owner->notifications()->get();
        $this->assertCount(1, $notifications);
        $data = $notifications->first()->data;
        $this->assertSame('offer_received', $data['type']);
        $this->assertStringContainsString('Mikel', $data['text']);
        $this->assertStringContainsString('Cien años de soledad', $data['text']);
        $this->assertStringContainsString('Rayuela', $data['text']);
        $this->assertSame(['resource' => 'offer', 'id' => $id], $data['link']);
        // Only the owner
        $this->assertCount(0, $this->me->notifications()->get());
    }

    /** The message is optional. */
    public function test_the_message_is_optional(): void
    {
        $this->propose($this->trade())
            ->assertCreated()
            ->assertJsonPath('data.message', null);
    }

    /** RN-07: a book offered in another trade (locked) can still be requested. */
    public function test_a_locked_book_can_be_requested(): void
    {
        $this->wanted->forceFill(['status' => 'locked'])->save();

        $this->propose($this->trade())->assertCreated();

        $this->assertBookStatus($this->wanted, 'locked');
    }

    /** RN-04: a donation book can only be donated, so it can't be requested in a trade or offered in one. */
    public function test_a_donation_book_cannot_be_traded(): void
    {
        $this->wanted->forceFill(['is_donation' => true])->save();
        $this->propose($this->trade())->assertConflict()->assertJsonPath('code', 'DONATION_ONLY');

        $this->wanted->forceFill(['is_donation' => false])->save();
        $this->mine->forceFill(['is_donation' => true])->save();
        $this->propose($this->trade())->assertConflict()->assertJsonPath('code', 'DONATION_ONLY');

        $this->assertDatabaseCount('offers', 0);
    }

    // ------------------------------------------------------------------
    // The form: 422
    // ------------------------------------------------------------------

    /** @return array<string, array{array<string, mixed>, string}> */
    public static function invalidBodies(): array
    {
        return [
            'no type' => [['type' => null], 'type'],
            'unknown type' => [['type' => 'swap'], 'type'],
            'no requested book' => [['requested_book_id' => null], 'requested_book_id'],
            'requested book does not exist' => [['requested_book_id' => 999999], 'requested_book_id'],
            // RN-03: a trade is exactly one book offered for one book requested
            'no offered book' => [['offered_book_id' => null], 'offered_book_id'],
            'offered book does not exist' => [['offered_book_id' => 999999], 'offered_book_id'],
            'message too long' => [['message' => str_repeat('a', 501)], 'message'],
        ];
    }

    /** An invalid form: 422 and nothing is created. */
    #[DataProvider('invalidBodies')]
    public function test_invalid_form_is_422(array $changes, string $field): void
    {
        $this->propose($this->trade($changes))
            ->assertUnprocessable()
            ->assertJsonValidationErrors([$field]);

        $this->assertNothingCreated();
    }

    /** Offering a book that isn't mine is a wrong form value: 422. */
    public function test_offering_someone_elses_book_is_422(): void
    {
        $notMine = Book::factory()->create();

        $this->propose($this->trade(['offered_book_id' => $notMine->id]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['offered_book_id']);

        $this->assertNothingCreated();
        $this->assertBookStatus($notMine, 'available');
    }

    // ------------------------------------------------------------------
    // Business rules: 409
    // ------------------------------------------------------------------

    /** RN-02: requesting my own book is 409 OWN_BOOK. */
    public function test_requesting_my_own_book_is_own_book(): void
    {
        $alsoMine = Book::factory()->for($this->me)->create();

        $this->propose($this->trade(['requested_book_id' => $alsoMine->id]))
            ->assertConflict()
            ->assertJsonPath('code', 'OWN_BOOK');

        $this->assertDatabaseCount('offers', 0);
        $this->assertBookStatus($this->mine, 'available');
    }

    /** @return array<string, array{string}> */
    public static function blockDirections(): array
    {
        return [
            'the owner blocked me' => ['owner'],
            'I blocked the owner' => ['me'],
        ];
    }

    /** RN-15: with a block in either direction, 409 USER_BLOCKED (the catalogue hides those books both ways). */
    #[DataProvider('blockDirections')]
    public function test_a_block_in_either_direction_is_user_blocked(string $blocker): void
    {
        $blocker === 'owner'
            ? $this->owner->blockedUsers()->attach($this->me)
            : $this->me->blockedUsers()->attach($this->owner);

        $this->propose($this->trade())
            ->assertConflict()
            ->assertJsonPath('code', 'USER_BLOCKED');

        $this->assertNothingCreated();
    }

    /** @return array<string, array{string}> */
    public static function unavailableStatuses(): array
    {
        return [
            'reserved' => ['reserved'],
            'paused' => ['paused'],
            'hidden' => ['hidden'],
            'withdrawn' => ['withdrawn'],
            'delivered' => ['delivered'],
        ];
    }

    /** CU-07 4a: requesting a book that is no longer available is 409 BOOK_NOT_AVAILABLE, nothing created. */
    #[DataProvider('unavailableStatuses')]
    public function test_requesting_an_unavailable_book_is_book_not_available(string $status): void
    {
        $this->wanted->forceFill(['status' => $status])->save();

        $this->propose($this->trade())
            ->assertConflict()
            ->assertJsonPath('code', 'BOOK_NOT_AVAILABLE');

        $this->assertNothingCreated(wantedStatus: $status);
    }

    /** @return array<string, array{string}> */
    public static function inactiveOwners(): array
    {
        return [
            'suspended' => ['suspended'],
            'deleted' => ['deleted'],
        ];
    }

    /** The book of a suspended or deleted owner isn't shown anywhere, so it can't be requested either. */
    #[DataProvider('inactiveOwners')]
    public function test_the_book_of_an_inactive_owner_is_book_not_available(string $status): void
    {
        $this->owner->forceFill(['status' => $status])->save();

        $this->propose($this->trade())
            ->assertConflict()
            ->assertJsonPath('code', 'BOOK_NOT_AVAILABLE');

        $this->assertNothingCreated();
    }

    /** RN-07: the same book can be in 10 open offers (closed ones don't count); the next one is 409 OFFER_LIMIT_REACHED. */
    public function test_a_book_can_be_offered_in_ten_open_offers(): void
    {
        $this->mine->forceFill(['status' => 'locked'])->save();
        $offers = fn (int $count, string $status) => Offer::factory()->count($count)->create([
            'requester_id' => $this->me->id,
            'book_offered_id' => $this->mine->id,
            'offer_status_id' => $this->statusId($status),
        ]);
        $offers(8, 'pending');
        $offers(1, 'counteroffer');
        $offers(3, 'cancelled');

        $this->propose($this->trade())->assertCreated();

        $another = Book::factory()->for($this->owner)->create();
        $this->propose($this->trade(['requested_book_id' => $another->id]))
            ->assertConflict()
            ->assertJsonPath('code', 'OFFER_LIMIT_REACHED')
            ->assertJsonPath('message', 'Ya has ofrecido «Rayuela» en 10 ofertas. Cancela una para hacer otra.');

        $this->assertDatabaseCount('offers', 13);
    }

    /** Offering a book of mine that isn't available (paused, reserved…) is 409 BOOK_NOT_AVAILABLE. */
    #[DataProvider('unavailableStatuses')]
    public function test_offering_an_unavailable_book_is_book_not_available(string $status): void
    {
        $this->mine->forceFill(['status' => $status])->save();

        $this->propose($this->trade())
            ->assertConflict()
            ->assertJsonPath('code', 'BOOK_NOT_AVAILABLE');

        $this->assertNothingCreated(mineStatus: $status);
    }

    // ------------------------------------------------------------------
    // One request per person and book
    // ------------------------------------------------------------------

    /** @return array<string, array{string}> */
    public static function openStatuses(): array
    {
        return [
            'pending' => ['pending'],
            'counteroffer' => ['counteroffer'],
        ];
    }

    /** Requesting a book I already have an open request for (with another of my books) is 409 OFFER_ALREADY_PENDING. */
    #[DataProvider('openStatuses')]
    public function test_a_second_open_request_for_the_same_book_is_offer_already_pending(string $status): void
    {
        Offer::factory()->create([
            'requester_id' => $this->me->id,
            'book_requested_id' => $this->wanted->id,
            'offer_status_id' => $this->statusId($status),
        ]);

        $this->propose($this->trade())
            ->assertConflict()
            ->assertJsonPath('code', 'OFFER_ALREADY_PENDING');

        $this->assertDatabaseCount('offers', 1);
        $this->assertBookStatus($this->mine, 'available');
    }

    /** @return array<string, array{string}> */
    public static function closedStatuses(): array
    {
        return [
            'rejected' => ['rejected'],
            'cancelled' => ['cancelled'],
            'completed' => ['completed'],
        ];
    }

    /** A closed request (rejected, cancelled, completed) doesn't stop me from asking again. */
    #[DataProvider('closedStatuses')]
    public function test_after_a_closed_request_i_can_ask_again(string $status): void
    {
        Offer::factory()->create([
            'requester_id' => $this->me->id,
            'book_requested_id' => $this->wanted->id,
            'offer_status_id' => $this->statusId($status),
        ]);

        $this->propose($this->trade())->assertCreated();
    }

    /** Someone else's open request for the same book doesn't stop me. */
    public function test_other_people_can_request_the_same_book(): void
    {
        Offer::factory()->create(['book_requested_id' => $this->wanted->id]);

        $this->propose($this->trade())->assertCreated();
    }

    // ------------------------------------------------------------------
    // Order of the checks
    // ------------------------------------------------------------------

    /** My own book that is also paused: OWN_BOOK comes first. */
    public function test_own_book_comes_before_not_available(): void
    {
        $alsoMine = Book::factory()->for($this->me)->status('paused')->create();

        $this->propose($this->trade(['requested_book_id' => $alsoMine->id]))
            ->assertConflict()
            ->assertJsonPath('code', 'OWN_BOOK');
    }

    /** Blocked and the book is also paused: USER_BLOCKED comes first. */
    public function test_user_blocked_comes_before_not_available(): void
    {
        $this->owner->blockedUsers()->attach($this->me);
        $this->wanted->forceFill(['status' => 'paused'])->save();

        $this->propose($this->trade())
            ->assertConflict()
            ->assertJsonPath('code', 'USER_BLOCKED');
    }
}
