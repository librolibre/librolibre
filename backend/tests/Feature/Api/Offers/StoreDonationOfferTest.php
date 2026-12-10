<?php

namespace Tests\Feature\Api\Offers;

use App\Models\Book;
use App\Models\Offer;
use App\Models\OfferStatus;
use App\Models\User;
use Database\Seeders\OfferStatusSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * POST /offers with type: donation (#59, RF-22, RN-04, CU-08): I ask for a book for free.
 *
 * Only for books marked «Trueque y donación» (is_donation: true). No book is offered, so no book is locked.
 * Several people can ask for the same book at once (the owner chooses later, #61), but the same person only once.
 * Like a trade: pending, a notification for the owner and the offer_created card in the chat.
 */
class StoreDonationOfferTest extends TestCase
{
    use RefreshDatabase;

    private User $me;

    private User $owner;

    private Book $wanted;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(OfferStatusSeeder::class);

        $this->me = User::factory()->create(['username' => 'Mikel']);
        $this->owner = User::factory()->create(['username' => 'Ane']);
        $this->wanted = Book::factory()->for($this->owner)->donation()->create(['title' => 'Cien años de soledad']);
    }

    /**
     * @param  array<string, mixed>  $changes
     * @return array<string, mixed>
     */
    private function donation(array $changes = []): array
    {
        return array_merge([
            'type' => 'donation',
            'requested_book_id' => $this->wanted->id,
        ], $changes);
    }

    /** @param  array<string, mixed>  $body */
    private function ask(array $body, ?User $user = null): TestResponse
    {
        return $this->withToken(($user ?? $this->me)->createToken('test')->plainTextToken)->postJson('/api/offers', $body);
    }

    private function assertNothingCreated(): void
    {
        $this->assertDatabaseCount('offers', 0);
        $this->assertDatabaseCount('messages', 0);
        $this->assertDatabaseCount('notifications', 0);
    }

    // ------------------------------------------------------------------
    // Created
    // ------------------------------------------------------------------

    /** 201: pending, with no offered book, and the requested book doesn't change. */
    public function test_ask_for_a_donation(): void
    {
        $response = $this->ask($this->donation(['message' => 'Lo recojo cuando quieras.']));

        $response->assertCreated()
            ->assertJsonPath('data.type', 'donation')
            ->assertJsonPath('data.status', 'pending')
            ->assertJsonPath('data.requested_book.id', $this->wanted->id)
            ->assertJsonPath('data.offered_book', null)
            ->assertJsonPath('data.requester.id', $this->me->id)
            ->assertJsonPath('data.owner.id', $this->owner->id)
            ->assertJsonPath('data.message', 'Lo recojo cuando quieras.');

        $this->assertDatabaseHas('offers', [
            'id' => $response->json('data.id'),
            'type' => 'donation',
            'requester_id' => $this->me->id,
            'book_requested_id' => $this->wanted->id,
            'book_offered_id' => null,
            'offer_status_id' => OfferStatus::where('code', 'pending')->value('id'),
        ]);
        $this->assertDatabaseHas('books', ['id' => $this->wanted->id, 'status' => 'available']);
    }

    /** The chat starts with the offer_created card, and the owner is notified (offer_received, naming me and the book). */
    public function test_card_and_notification(): void
    {
        $id = $this->ask($this->donation())->assertCreated()->json('data.id');

        $this->assertDatabaseHas('messages', ['offer_id' => $id, 'type' => 'offer_created', 'user_sender_id' => null]);

        $data = $this->owner->notifications()->firstOrFail()->data;
        $this->assertSame('offer_received', $data['type']);
        $this->assertStringContainsString('Mikel', $data['text']);
        $this->assertStringContainsString('Cien años de soledad', $data['text']);
        $this->assertSame(['resource' => 'offer', 'id' => $id], $data['link']);
    }

    /** Several people can ask for the same book at once: the owner chooses later (#61). */
    public function test_several_people_can_ask_for_the_same_book(): void
    {
        $this->ask($this->donation())->assertCreated();
        $this->app['auth']->forgetGuards();
        $this->ask($this->donation(), User::factory()->create())->assertCreated();

        $this->assertDatabaseCount('offers', 2);
    }

    // ------------------------------------------------------------------
    // The form: 422
    // ------------------------------------------------------------------

    /** A donation has no offered book: sending one is 422. */
    public function test_offered_book_in_a_donation_is_422(): void
    {
        $mine = Book::factory()->for($this->me)->create();

        $this->ask($this->donation(['offered_book_id' => $mine->id]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['offered_book_id']);

        $this->assertNothingCreated();
        $this->assertDatabaseHas('books', ['id' => $mine->id, 'status' => 'available']);
    }

    /** The message is optional, up to 500 characters. */
    public function test_message_is_optional_up_to_500_characters(): void
    {
        $this->ask($this->donation(['message' => str_repeat('a', 501)]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['message']);
        $this->assertNothingCreated();

        $this->app['auth']->forgetGuards();
        $this->ask($this->donation(['message' => str_repeat('a', 500)]))->assertCreated();
    }

    // ------------------------------------------------------------------
    // Business rules: 409
    // ------------------------------------------------------------------

    /** RN-04: a trade-only book can't be asked for as a donation: 409 TRADE_ONLY. */
    public function test_a_trade_only_book_is_trade_only(): void
    {
        $this->wanted->forceFill(['is_donation' => false])->save();

        $this->ask($this->donation())
            ->assertConflict()
            ->assertJsonPath('code', 'TRADE_ONLY');

        $this->assertNothingCreated();
    }

    /** RN-02: asking for my own book is 409 OWN_BOOK. */
    public function test_asking_for_my_own_book_is_own_book(): void
    {
        $alsoMine = Book::factory()->for($this->me)->donation()->create();

        $this->ask($this->donation(['requested_book_id' => $alsoMine->id]))
            ->assertConflict()
            ->assertJsonPath('code', 'OWN_BOOK');

        $this->assertNothingCreated();
    }

    /** RN-15: a block in either direction is 409 USER_BLOCKED. */
    public function test_a_block_is_user_blocked(): void
    {
        $this->owner->blockedUsers()->attach($this->me);

        $this->ask($this->donation())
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

    /** A book that is no longer available: 409 BOOK_NOT_AVAILABLE. */
    #[DataProvider('unavailableStatuses')]
    public function test_an_unavailable_book_is_book_not_available(string $status): void
    {
        $this->wanted->forceFill(['status' => $status])->save();

        $this->ask($this->donation())
            ->assertConflict()
            ->assertJsonPath('code', 'BOOK_NOT_AVAILABLE');

        $this->assertNothingCreated();
    }

    /** Not available comes before trade only: a paused trade-only book says BOOK_NOT_AVAILABLE. */
    public function test_not_available_comes_before_trade_only(): void
    {
        $this->wanted->forceFill(['status' => 'paused', 'is_donation' => false])->save();

        $this->ask($this->donation())
            ->assertConflict()
            ->assertJsonPath('code', 'BOOK_NOT_AVAILABLE');
    }

    /** I already have an open request for this book (donation or trade): 409 OFFER_ALREADY_PENDING. */
    public function test_a_second_request_from_me_is_offer_already_pending(): void
    {
        Offer::factory()->donation()->create([
            'requester_id' => $this->me->id,
            'book_requested_id' => $this->wanted->id,
        ]);

        $this->ask($this->donation())
            ->assertConflict()
            ->assertJsonPath('code', 'OFFER_ALREADY_PENDING');

        $this->assertDatabaseCount('offers', 1);
    }
}
