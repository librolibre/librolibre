<?php

namespace Tests\Feature\Console;

use App\Models\Book;
use App\Models\Message;
use App\Models\Offer;
use App\Models\User;
use Database\Seeders\OfferStatusSeeder;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Api\Offers\CreatesOffers;
use Tests\TestCase;

/**
 * php artisan offers:expire (#57, RN-10): an offer with no answer in 3 days (pending, or counteroffer since the
 * counteroffer) is cancelled. Its offered book is free again, the chat gets a cancelled card with reason expired,
 * and both parties are notified. Scheduled every hour.
 */
class ExpireOffersTest extends TestCase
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
        $this->mine = Book::factory()->for($this->mikel)->status('locked')->create();
        // The factory sets expires_at to 3 days from now
        $this->offer = $this->makeOffer($this->mikel, $this->wanted, 'pending', 'trade', $this->mine);
    }

    public function test_an_offer_with_no_answer_in_3_days_is_cancelled(): void
    {
        $this->travel(3)->days();

        $this->artisan('offers:expire')->expectsOutput('Solicitudes caducadas: 1.')->assertSuccessful();

        $this->assertOfferIs($this->offer, 'cancelled');
        $this->assertBookIs($this->mine, 'available');
        $this->assertBookIs($this->wanted, 'available');

        $card = Message::where('offer_id', $this->offer->id)->sole();
        $this->assertSame('cancelled', $card->type);
        $this->assertSame(['reason' => 'expired'], $card->payload);
    }

    /** Both parties are told, each from their side. */
    public function test_both_parties_are_notified(): void
    {
        $this->travel(3)->days();

        $this->artisan('offers:expire')->assertSuccessful();

        $this->assertSame([[
            'type' => 'offer_cancelled',
            'text' => 'Tu solicitud de «Cien años de soledad» ha caducado: pasaron 3 días sin respuesta.',
            'link' => ['resource' => 'offer', 'id' => $this->offer->id],
        ]], $this->notificationsOf($this->mikel));
        $this->assertSame(
            'La solicitud de Mikel por «Cien años de soledad» ha caducado: pasaron 3 días sin respuesta.',
            $this->notificationsOf($this->ane)[0]['text'],
        );
    }

    public function test_an_offer_before_its_3_days_is_left_alone(): void
    {
        $this->travel(3)->days();
        $this->travel(-1)->minutes();

        $this->artisan('offers:expire')->expectsOutput('Solicitudes caducadas: 0.')->assertSuccessful();

        $this->assertOfferIs($this->offer, 'pending');
        $this->assertDatabaseCount('messages', 0);
        $this->assertDatabaseCount('notifications', 0);
    }

    /** RN-10: the counteroffer starts the 3 days again; then it expires like a pending one. */
    public function test_the_counteroffer_starts_the_3_days_again(): void
    {
        $other = Book::factory()->for($this->mikel)->create();
        $this->travel(2)->days();
        $this->postAction($this->offer, 'counteroffer', $this->ane, ['offered_book_id' => $other->id])->assertOk();

        // 4 days after the request, 2 after the counteroffer: still open
        $this->travel(2)->days();
        $this->artisan('offers:expire')->assertSuccessful();
        $this->assertOfferIs($this->offer, 'counteroffer');

        // 3 days after the counteroffer: expired, and the book the owner asked for is free again
        $this->travel(1)->days();
        $this->artisan('offers:expire')->assertSuccessful();
        $this->assertOfferIs($this->offer, 'cancelled');
        $this->assertBookIs($other, 'available');
    }

    public function test_a_donation_request_expires_too(): void
    {
        $gift = Book::factory()->for($this->ane)->donation()->create();
        $donation = $this->makeOffer($this->mikel, $gift, 'pending', 'donation');
        $this->travel(4)->days();

        $this->artisan('offers:expire')->expectsOutput('Solicitudes caducadas: 2.')->assertSuccessful();

        $this->assertOfferIs($donation, 'cancelled');
        $this->assertBookIs($gift, 'available');
    }

    /** Closed offers never expire, even with an old date. */
    public function test_closed_offers_are_left_alone(): void
    {
        $this->offer->forceFill(['offer_status_id' => $this->statusId('accepted')])->save();
        $this->travel(10)->days();

        $this->artisan('offers:expire')->expectsOutput('Solicitudes caducadas: 0.')->assertSuccessful();

        $this->assertOfferIs($this->offer, 'accepted');
        $this->assertDatabaseCount('messages', 0);
    }

    /** It runs every hour, on one server only. */
    public function test_it_is_scheduled_every_hour(): void
    {
        $event = collect(app(Schedule::class)->events())
            ->first(fn (Event $event) => str_contains((string) $event->command, 'offers:expire'));

        $this->assertNotNull($event);
        $this->assertSame('0 * * * *', $event->expression);
        $this->assertTrue($event->onOneServer);
    }
}
