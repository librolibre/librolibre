<?php

namespace Tests\Feature\Api\Blocks;

use App\Models\Block;
use App\Models\Book;
use App\Models\Message;
use App\Models\User;
use Database\Seeders\OfferStatusSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Api\Offers\CreatesOffers;
use Tests\TestCase;

/**
 * GET/POST /blocks and DELETE /blocks/{user} (#73, RF-32, RN-15, CU-16), and what a block does in the rest of the app:
 * neither sees the other's books, asks for them or writes; the blocked one gets 404 on the blocker's profile and books.
 */
class BlockUserTest extends TestCase
{
    use CreatesOffers;
    use RefreshDatabase;

    private User $ane;

    private User $mikel;

    private Book $anesBook;

    private Book $mikelsBook;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(OfferStatusSeeder::class);

        $this->ane = User::factory()->create(['username' => 'Ane']);
        $this->mikel = User::factory()->create(['username' => 'Mikel']);
        $this->anesBook = Book::factory()->for($this->ane)->create(['title' => 'Patria']);
        $this->mikelsBook = Book::factory()->for($this->mikel)->create(['title' => 'Rayuela']);
    }

    private function as(User $user): static
    {
        $this->app['auth']->forgetGuards();

        return $this->withToken($user->createToken('test')->plainTextToken);
    }

    private function block(User $who, mixed $whom): TestResponse
    {
        return $this->as($who)->postJson('/api/blocks', ['user_id' => $whom instanceof User ? $whom->id : $whom]);
    }

    private function unblock(User $who, User $whom): TestResponse
    {
        return $this->as($who)->deleteJson("/api/blocks/{$whom->id}");
    }

    public function test_visitor_gets_401(): void
    {
        $this->getJson('/api/blocks')->assertUnauthorized();
        $this->postJson('/api/blocks', ['user_id' => $this->mikel->id])->assertUnauthorized();
        $this->deleteJson("/api/blocks/{$this->mikel->id}")->assertUnauthorized();
    }

    // ------------------------------------------------------------------ block, unblock, list

    public function test_block_and_unblock(): void
    {
        $this->block($this->ane, $this->mikel)->assertNoContent();
        $this->assertDatabaseHas('blocks', ['user_blocker_id' => $this->ane->id, 'user_blocked_id' => $this->mikel->id]);

        $this->unblock($this->ane, $this->mikel)->assertNoContent();
        $this->assertDatabaseCount('blocks', 0);
    }

    public function test_blocking_twice_gets_409(): void
    {
        $this->block($this->ane, $this->mikel);

        $this->block($this->ane, $this->mikel)->assertConflict()->assertJsonPath('code', 'ALREADY_BLOCKED');

        $this->assertDatabaseCount('blocks', 1);
    }

    /** Each one's block is their own: both can block each other, and unblocking removes only mine. */
    public function test_both_can_block_each_other(): void
    {
        $this->block($this->ane, $this->mikel)->assertNoContent();
        $this->block($this->mikel, $this->ane)->assertNoContent();

        $this->unblock($this->ane, $this->mikel)->assertNoContent();

        $this->assertSame([$this->mikel->id], Block::pluck('user_blocker_id')->all());
    }

    public function test_invalid_user_gets_422(): void
    {
        $deleted = User::factory()->create(['status' => 'deleted']);

        foreach ([$this->ane, $deleted, 999999, null, 'mikel'] as $whom) {
            $this->block($this->ane, $whom)->assertUnprocessable()->assertJsonValidationErrors('user_id');
        }
        $this->assertDatabaseCount('blocks', 0);
    }

    /** Not blocked, blocked by someone else, or blocking me: there is nothing of mine to remove. */
    public function test_unblocking_someone_i_have_not_blocked_gets_404(): void
    {
        Block::factory()->create(['user_blocker_id' => $this->mikel->id, 'user_blocked_id' => $this->ane->id]);

        $this->unblock($this->ane, $this->mikel)->assertNotFound()
            ->assertJsonPath('message', 'El recurso no existe o no es visible para el usuario.');
        $this->as($this->ane)->deleteJson('/api/blocks/999999')->assertNotFound();
        $this->assertDatabaseCount('blocks', 1);
    }

    /** Only the ones I blocked, by name, without deleted accounts. */
    public function test_lists_the_users_i_have_blocked(): void
    {
        $zoe = User::factory()->create(['username' => 'Zoe']);
        $deleted = User::factory()->create(['status' => 'deleted']);
        foreach ([$zoe, $this->mikel, $deleted] as $user) {
            $this->ane->blockedUsers()->attach($user->id);
        }
        $zoe->blockedUsers()->attach($this->ane->id);

        $this->as($this->ane)->getJson('/api/blocks')->assertOk()->assertExactJson(['data' => [
            ['id' => $this->mikel->id, 'username' => 'Mikel', 'photo_url' => null],
            ['id' => $zoe->id, 'username' => 'Zoe', 'photo_url' => null],
        ]]);
        $this->as($this->mikel)->getJson('/api/blocks')->assertExactJson(['data' => []]);
    }

    // ------------------------------------------------------------------ what a block does

    public function test_neither_sees_the_others_books_in_the_catalogue_until_unblocked(): void
    {
        $catalogue = fn (User $user) => $this->as($user)->getJson('/api/catalog')->json('data.*.title');

        $this->block($this->ane, $this->mikel);
        $this->assertSame([], $catalogue($this->ane));
        $this->assertSame([], $catalogue($this->mikel));

        $this->unblock($this->ane, $this->mikel);
        $this->assertSame(['Rayuela'], $catalogue($this->ane));
        $this->assertSame(['Patria'], $catalogue($this->mikel));
    }

    public function test_the_blocked_user_gets_404_on_the_blockers_profile_and_books(): void
    {
        $this->block($this->ane, $this->mikel);

        foreach (["users/{$this->ane->id}", "users/{$this->ane->id}/books", "users/{$this->ane->id}/ratings", "books/{$this->anesBook->id}"] as $url) {
            $this->as($this->mikel)->getJson("/api/{$url}")->assertNotFound();
        }
    }

    public function test_the_blocker_still_sees_the_profile_marked_as_blocked(): void
    {
        $this->block($this->ane, $this->mikel);

        $this->as($this->ane)->getJson("/api/users/{$this->mikel->id}")->assertOk()->assertJsonPath('data.blocked_by_me', true);
    }

    public function test_neither_can_ask_the_other_for_a_book(): void
    {
        $this->block($this->ane, $this->mikel);
        $ask = fn (User $user, Book $wanted, Book $mine) => $this->as($user)->postJson('/api/offers', [
            'type' => 'trade', 'requested_book_id' => $wanted->id, 'offered_book_id' => $mine->id,
        ]);

        $ask($this->ane, $this->mikelsBook, $this->anesBook)->assertConflict()->assertJsonPath('code', 'USER_BLOCKED');
        $ask($this->mikel, $this->anesBook, $this->mikelsBook)->assertConflict()->assertJsonPath('code', 'USER_BLOCKED');
    }

    // ------------------------------------------------------------------ the requests between the two (RN-15)

    /** Whoever blocks, and whoever made the request: it is cancelled and the offered book is free again. */
    #[DataProvider('openOffers')]
    public function test_open_requests_between_the_two_are_cancelled(string $status, bool $blockerIsRequester): void
    {
        $this->mikelsBook->forceFill(['status' => 'locked'])->save();
        $offer = $this->makeOffer($this->mikel, $this->anesBook, $status, offered: $this->mikelsBook);
        [$blocker, $blocked] = $blockerIsRequester ? [$this->mikel, $this->ane] : [$this->ane, $this->mikel];

        $this->block($blocker, $blocked)->assertNoContent();

        $this->assertOfferIs($offer, 'cancelled');
        $this->assertBookIs($this->mikelsBook, 'available');
        $this->assertBookIs($this->anesBook, 'available');
        $this->assertSame([], $this->notificationsOf($blocker));
        $this->assertSame([[
            'type' => 'offer_cancelled',
            'text' => $blockerIsRequester ? 'Mikel ha cancelado su solicitud de «Patria».' : 'Tu solicitud de «Patria» se ha cancelado.',
            'link' => ['resource' => 'offer', 'id' => $offer->id],
        ]], $this->notificationsOf($blocked));
        // The card gives no reason either: the blocked user isn't told it was a block
        $card = Message::sole();
        $this->assertSame(['cancelled', null], [$card->type, $card->payload]);
    }

    public static function openOffers(): array
    {
        return [['pending', true], ['pending', false], ['counteroffer', true], ['counteroffer', false]];
    }

    /** Only open ones, and only between the two: an accepted exchange goes on, and other people's are untouched. */
    public function test_other_requests_are_not_touched(): void
    {
        $leire = User::factory()->create();
        $accepted = $this->makeOffer($this->mikel, $this->anesBook, 'accepted');
        $completed = $this->makeOffer($this->mikel, $this->anesBook, 'completed');
        $leires = $this->makeOffer($leire, $this->anesBook);
        $toLeire = $this->makeOffer($this->mikel, Book::factory()->for($leire)->create());

        $this->block($this->ane, $this->mikel)->assertNoContent();

        $this->assertOfferIs($accepted, 'accepted');
        $this->assertOfferIs($completed, 'completed');
        $this->assertOfferIs($leires, 'pending');
        $this->assertOfferIs($toLeire, 'pending');
        $this->assertDatabaseCount('notifications', 0);
    }

    /** Several at once, in both directions. */
    public function test_every_open_request_between_the_two_is_cancelled(): void
    {
        $offers = [
            $this->makeOffer($this->mikel, $this->anesBook),
            $this->makeOffer($this->mikel, Book::factory()->for($this->ane)->donation()->create(), type: 'donation'),
            $this->makeOffer($this->ane, $this->mikelsBook),
        ];

        $this->block($this->ane, $this->mikel)->assertNoContent();

        foreach ($offers as $offer) {
            $this->assertOfferIs($offer, 'cancelled');
        }
        $this->assertCount(3, $this->notificationsOf($this->mikel));
    }

    /** All or nothing: if a request can't be cancelled, there is no block either. */
    public function test_nothing_changes_if_cancelling_fails(): void
    {
        $offer = $this->makeOffer($this->mikel, $this->anesBook);
        Message::creating(fn () => throw new \RuntimeException('falla'));

        $this->block($this->ane, $this->mikel)->assertInternalServerError();

        $this->assertDatabaseCount('blocks', 0);
        $this->assertOfferIs($offer, 'pending');
    }
}
