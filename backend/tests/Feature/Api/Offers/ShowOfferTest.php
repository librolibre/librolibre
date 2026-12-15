<?php

namespace Tests\Feature\Api\Offers;

use App\Models\Book;
use App\Models\Message;
use App\Models\Offer;
use App\Models\User;
use Database\Seeders\OfferStatusSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * GET /offers/{offer} (#65, CU-11): one request, for its two parties and for admins.
 *
 * Anyone else gets 404, as if it didn't exist (#65), and so does a missing offer. The "me / other" fields and
 * unread_messages depend on who is looking (null for an admin who only looks). Closed requests can still be
 * seen (history). Someone who blocked me or deleted their account is «Usuario desconocido», and a book I can
 * no longer see shows only its title and author.
 */
class ShowOfferTest extends TestCase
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
        $this->mine = Book::factory()->for($this->me)->status('locked')->create(['title' => 'Rayuela']);
        $this->offer = $this->makeOffer($this->me, $this->wanted, 'pending', 'trade', $this->mine);
    }

    private function show(Offer|int $offer, ?User $user = null): TestResponse
    {
        $id = $offer instanceof Offer ? $offer->id : $offer;

        // Authentication necessary after each request because if not the guard keeps the user of the previous request
        $this->app['auth']->forgetGuards();

        return $this->withToken(($user ?? $this->me)->createToken('test')->plainTextToken)->getJson("/api/offers/{$id}");
    }

    // ------------------------------------------------------------------
    // Access
    // ------------------------------------------------------------------

    /** Without a token, 401. */
    public function test_requires_a_token(): void
    {
        $this->getJson("/api/offers/{$this->offer->id}")->assertUnauthorized();
    }

    /** The requester sees the whole Offer. */
    public function test_the_requester_sees_it(): void
    {
        $this->show($this->offer)
            ->assertOk()
            ->assertJsonPath('data.id', $this->offer->id)
            ->assertJsonPath('data.type', 'trade')
            ->assertJsonPath('data.status', 'pending')
            ->assertJsonPath('data.requested_book.id', $this->wanted->id)
            ->assertJsonPath('data.requested_book.title', 'Cien años de soledad')
            ->assertJsonPath('data.offered_book.id', $this->mine->id)
            ->assertJsonPath('data.requester.username', 'Mikel')
            ->assertJsonPath('data.owner.username', 'Ane');
    }

    /** The owner of the requested book sees it too. */
    public function test_the_owner_sees_it(): void
    {
        $this->show($this->offer, $this->owner)
            ->assertOk()
            ->assertJsonPath('data.id', $this->offer->id);
    }

    /** Anyone else gets 404 and nothing of the offer: they don't even learn that it exists. */
    public function test_someone_else_gets_404(): void
    {
        // Debug off, as in production: with debug on (CI) Laravel adds the exception details to the body
        config(['app.debug' => false]);

        $this->show($this->offer, User::factory()->create())
            ->assertNotFound()
            ->assertExactJson(['message' => 'El recurso no existe o no es visible para el usuario.']);
    }

    /** An admin sees any offer, with the real people; the "me / other" fields have no side, so they are null. */
    public function test_an_admin_sees_any_offer(): void
    {
        $this->show($this->offer, User::factory()->admin()->create())
            ->assertOk()
            ->assertJsonPath('data.id', $this->offer->id)
            ->assertJsonPath('data.requester.username', 'Mikel')
            ->assertJsonPath('data.owner.username', 'Ane')
            ->assertJsonPath('data.delivery_confirmed_by_me', null)
            ->assertJsonPath('data.delivery_confirmed_by_other', null)
            ->assertJsonPath('data.unread_messages', null);
    }

    /** A missing offer is 404 with the usual message. */
    public function test_a_missing_offer_is_404(): void
    {
        $this->show(999999)
            ->assertNotFound()
            ->assertExactJson(['message' => 'El recurso no existe o no es visible para el usuario.']);
    }

    // ------------------------------------------------------------------
    // People and books I can no longer see
    // ------------------------------------------------------------------

    /** The owner blocked me: they are «Usuario desconocido» and their book only a title and author. */
    public function test_someone_who_blocked_me_is_unknown(): void
    {
        $this->owner->blockedUsers()->attach($this->me->id);

        $this->show($this->offer)
            ->assertOk()
            ->assertJsonPath('data.owner', ['id' => null, 'username' => 'Usuario desconocido', 'photo_url' => null])
            ->assertJsonPath('data.requested_book', ['id' => null, 'title' => 'Cien años de soledad', 'author' => $this->wanted->author])
            // My own side is untouched
            ->assertJsonPath('data.requester.username', 'Mikel')
            ->assertJsonPath('data.offered_book.id', $this->mine->id);
    }

    /** One way only, as on profiles (UserPolicy): whoever blocked still sees the other person. */
    public function test_whoever_blocked_still_sees_the_other_person(): void
    {
        $this->owner->blockedUsers()->attach($this->me->id);

        $this->show($this->offer, $this->owner)
            ->assertOk()
            ->assertJsonPath('data.requester.username', 'Mikel')
            ->assertJsonPath('data.offered_book.id', $this->mine->id);
    }

    /** A deleted account is «Usuario desconocido» too, not its anonymised name. */
    public function test_a_deleted_account_is_unknown(): void
    {
        $this->owner->forceFill(['status' => 'deleted'])->save();

        $this->show($this->offer)
            ->assertOk()
            ->assertJsonPath('data.owner.username', 'Usuario desconocido')
            ->assertJsonPath('data.requested_book.id', null);
    }

    /** A hidden or withdrawn book is gone for the other party: only its title and author are left. */
    public function test_a_hidden_book_only_keeps_its_title_and_author(): void
    {
        $this->wanted->forceFill(['status' => 'hidden'])->save();

        $this->show($this->offer)
            ->assertOk()
            ->assertJsonPath('data.requested_book', ['id' => null, 'title' => 'Cien años de soledad', 'author' => $this->wanted->author])
            ->assertJsonPath('data.owner.username', 'Ane');
    }

    /** Its owner and admins still see the whole book. */
    public function test_the_owner_and_admins_still_see_a_hidden_book(): void
    {
        $this->wanted->forceFill(['status' => 'withdrawn'])->save();

        $this->show($this->offer, $this->owner)->assertJsonPath('data.requested_book.id', $this->wanted->id);
        $this->show($this->offer, User::factory()->admin()->create())->assertJsonPath('data.requested_book.id', $this->wanted->id);
    }

    // ------------------------------------------------------------------
    // Content
    // ------------------------------------------------------------------

    /** "me" and "other" are from the side of whoever is looking. */
    public function test_me_and_other_depend_on_who_is_looking(): void
    {
        $accepted = $this->makeOffer($this->me, Book::factory()->for($this->owner)->create(), 'accepted', attributes: [
            'requester_confirmed_at' => now(),
        ]);

        // I (the requester) confirmed; the owner didn't
        $this->show($accepted)
            ->assertJsonPath('data.delivery_confirmed_by_me', true)
            ->assertJsonPath('data.delivery_confirmed_by_other', false);
        $this->show($accepted, $this->owner)
            ->assertJsonPath('data.delivery_confirmed_by_me', false)
            ->assertJsonPath('data.delivery_confirmed_by_other', true);
    }

    /** unread_messages from the side of whoever is looking. */
    public function test_unread_messages_depend_on_who_is_looking(): void
    {
        $read = Carbon::parse('2026-12-01 10:00:00');
        $this->offer->forceFill(['requester_last_read_at' => $read])->save();
        Message::factory()->card('offer_created')->create(['offer_id' => $this->offer->id, 'created_at' => $read]);

        // I read it when the card arrived; the owner never opened the chat
        $this->show($this->offer)->assertJsonPath('data.unread_messages', 0);
        $this->show($this->offer, $this->owner)->assertJsonPath('data.unread_messages', 1);
    }

    /** A donation request has no offered book. */
    public function test_a_donation_has_no_offered_book(): void
    {
        $donation = $this->makeOffer($this->me, Book::factory()->for($this->owner)->donation()->create(), 'pending', 'donation');

        $this->show($donation)
            ->assertOk()
            ->assertJsonPath('data.type', 'donation')
            ->assertJsonPath('data.offered_book', null);
    }

    /** Closed requests can still be seen (they are in the history), without an expiry date. */
    public function test_a_closed_request_can_still_be_seen(): void
    {
        $cancelled = $this->makeOffer($this->me, Book::factory()->for($this->owner)->create(), 'cancelled');

        $this->show($cancelled)
            ->assertOk()
            ->assertJsonPath('data.status', 'cancelled')
            ->assertJsonPath('data.expires_at', null);
    }
}
