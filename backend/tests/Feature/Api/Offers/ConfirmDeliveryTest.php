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
 * POST /offers/{offer}/confirm-delivery (#63, RF-25, RN-11, CU-12).
 *
 * The first confirmation keeps the exchange accepted and asks the other party; the second completes it: the books are
 * delivered and both can rate. Confirming twice changes nothing (200). Not a party: 404. An admin: 403.
 * Completing it alone after 3 days is in CompleteOffersTest.
 */
class ConfirmDeliveryTest extends TestCase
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
        $this->wanted = Book::factory()->for($this->ane)->status('reserved')->create(['title' => 'Patria']);
        $this->mine = Book::factory()->for($this->mikel)->status('reserved')->create(['title' => 'Rayuela']);
        $this->offer = $this->makeOffer($this->mikel, $this->wanted, 'accepted', 'trade', $this->mine);
    }

    private function confirm(User $user, Offer|int|null $offer = null): TestResponse
    {
        return $this->postAction($offer ?? $this->offer, 'confirm-delivery', $user);
    }

    // ------------------------------------------------------------------ who and when

    public function test_visitor_gets_401(): void
    {
        $this->postJson("/api/offers/{$this->offer->id}/confirm-delivery")->assertUnauthorized();
    }

    public function test_only_the_two_parties_can_confirm(): void
    {
        $this->confirm(User::factory()->create())->assertNotFound();
        $this->confirm(User::factory()->admin()->create())->assertForbidden();
        $this->confirm($this->mikel, 999999)->assertNotFound();

        $this->assertNull($this->offer->fresh()->requester_confirmed_at);
        $this->assertNull($this->offer->fresh()->owner_confirmed_at);
    }

    #[DataProvider('notAccepted')]
    public function test_only_an_accepted_exchange_can_be_confirmed(string $status): void
    {
        $this->offer->forceFill(['offer_status_id' => $this->statusId($status)])->save();

        $this->confirm($this->mikel)->assertConflict()->assertJsonPath('code', 'INVALID_STATUS');

        $this->assertOfferIs($this->offer, $status);
        $this->assertDatabaseCount('messages', 0);
    }

    public static function notAccepted(): array
    {
        return [['pending'], ['counteroffer'], ['rejected'], ['cancelled'], ['completed']];
    }

    // ------------------------------------------------------------------ the first confirmation

    /** Whoever goes first: still accepted, books still reserved, and the other one is asked to confirm. */
    #[DataProvider('whoGoesFirst')]
    public function test_the_first_confirmation_waits_for_the_other(bool $requesterFirst): void
    {
        $this->freezeSecond();
        [$first, $second] = $requesterFirst ? [$this->mikel, $this->ane] : [$this->ane, $this->mikel];

        $this->confirm($first)->assertOk()
            ->assertJsonPath('data.status', 'accepted')
            ->assertJsonPath('data.delivery_confirmed_by_me', true)
            ->assertJsonPath('data.delivery_confirmed_by_other', false)
            ->assertJsonPath('data.unread_messages', 0);

        $offer = $this->offer->fresh();
        $this->assertTrue(now()->equalTo($requesterFirst ? $offer->requester_confirmed_at : $offer->owner_confirmed_at));
        $this->assertNull($requesterFirst ? $offer->owner_confirmed_at : $offer->requester_confirmed_at);
        $this->assertBookIs($this->wanted, 'reserved');
        $this->assertBookIs($this->mine, 'reserved');
        $this->assertSame(['delivery_confirmed'], Message::pluck('type')->all());
        $this->assertSame([[
            'type' => 'delivery_pending',
            'text' => $first->username.' ha confirmado la entrega de «Patria». Confírmala tú también; si no, se completará sola en 3 días.',
            'link' => ['resource' => 'offer', 'id' => $this->offer->id],
        ]], $this->notificationsOf($second));
        $this->assertSame([], $this->notificationsOf($first));
    }

    public static function whoGoesFirst(): array
    {
        return ['the requester' => [true], 'the owner' => [false]];
    }

    public function test_confirming_twice_changes_nothing(): void
    {
        $this->confirm($this->mikel)->assertOk();
        $before = $this->offer->fresh()->requester_confirmed_at;
        $this->travel(1)->hours();

        $this->confirm($this->mikel)->assertOk()->assertJsonPath('data.status', 'accepted');

        $this->assertEquals($before, $this->offer->fresh()->requester_confirmed_at);
        $this->assertDatabaseCount('messages', 1);
        $this->assertDatabaseCount('notifications', 1);
    }

    // ------------------------------------------------------------------ the second one

    public function test_the_second_confirmation_completes_the_exchange(): void
    {
        $this->confirm($this->mikel)->assertOk();

        $this->confirm($this->ane)->assertOk()
            ->assertJsonPath('data.status', 'completed')
            ->assertJsonPath('data.delivery_confirmed_by_me', true)
            ->assertJsonPath('data.delivery_confirmed_by_other', true)
            ->assertJsonPath('data.unread_messages', 0);

        $this->assertOfferIs($this->offer, 'completed');
        $this->assertBookIs($this->wanted, 'delivered');
        $this->assertBookIs($this->mine, 'delivered');
        $this->assertSame(['delivery_confirmed', 'delivery_confirmed', 'completed'], Message::orderBy('id')->pluck('type')->all());
        $this->assertNull(Message::where('type', 'completed')->sole()->payload);
        $this->assertContains('El intercambio de «Patria» se ha completado. Ya puedes valorar a Mikel.', array_column($this->notificationsOf($this->ane), 'text'));
        $this->assertContains('El intercambio de «Patria» se ha completado. Ya puedes valorar a Ane.', array_column($this->notificationsOf($this->mikel), 'text'));
    }

    /** The double click of whoever completes it: the second click finds it completed, and is not an error either. */
    public function test_double_click_on_the_second_confirmation(): void
    {
        $this->confirm($this->mikel);
        $this->confirm($this->ane)->assertOk();

        $this->confirm($this->ane)->assertOk()->assertJsonPath('data.status', 'completed');

        $this->assertDatabaseCount('messages', 3);
        $this->assertDatabaseCount('notifications', 3);
    }

    public function test_a_donation_is_completed_too(): void
    {
        $gift = Book::factory()->for($this->ane)->donation()->status('reserved')->create();
        $donation = $this->makeOffer($this->mikel, $gift, 'accepted', 'donation');

        $this->confirm($this->ane, $donation)->assertOk();
        $this->confirm($this->mikel, $donation)->assertOk()->assertJsonPath('data.status', 'completed');

        $this->assertBookIs($gift, 'delivered');
    }

    /** The books leave the catalogue, and both profiles count the exchange. */
    public function test_the_effects_are_seen_in_the_rest_of_the_app(): void
    {
        $this->assertCount(2, $this->getJson('/api/catalog')->json('data'));
        $this->confirm($this->mikel);
        $this->confirm($this->ane);
        $this->app['auth']->forgetGuards();

        $this->getJson('/api/catalog')->assertJsonCount(0, 'data');
        foreach ([$this->mikel, $this->ane] as $user) {
            $this->getJson("/api/users/{$user->id}")->assertJsonPath('data.exchanges_count', 1);
        }
    }

    /** All or nothing: if the card can't be saved, nobody has confirmed. */
    public function test_nothing_changes_if_something_fails(): void
    {
        Message::creating(fn () => throw new \RuntimeException('falla'));

        $this->confirm($this->mikel)->assertInternalServerError();

        $this->assertNull($this->offer->fresh()->requester_confirmed_at);
        $this->assertDatabaseCount('notifications', 0);
    }
}
