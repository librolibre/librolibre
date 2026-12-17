<?php

namespace Tests\Feature\Api\Offers;

use App\Models\Book;
use App\Models\User;
use Database\Seeders\OfferStatusSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Choosing who gets a donation (#61, HU-16, RF-23, RN-06).
 *
 * The owner lists the requests for one of their books (GET /offers?inbox=received&book_id=…) and accepts one
 * (POST /offers/{offer}/accept): the others become rejected and those people are notified, and the book is reserved.
 */
class DonationRecipientTest extends TestCase
{
    use CreatesOffers;
    use RefreshDatabase;

    public function test_the_owner_chooses_who_gets_the_book(): void
    {
        $this->seed(OfferStatusSeeder::class);

        $ane = User::factory()->create();
        $gift = Book::factory()->for($ane)->donation()->create(['title' => 'Momo']);
        $people = User::factory()->count(3)->create();
        $requests = $people->map(fn (User $person) => $this->makeOffer($person, $gift, 'pending', 'donation'));
        // A request for another book of hers doesn't appear in this list
        $this->makeOffer($people[0], Book::factory()->for($ane)->create());

        // Ane sees the three pending requests for her book
        $token = $ane->createToken('test')->plainTextToken;
        $listed = $this->withToken($token)->getJson("/api/offers?inbox=received&book_id={$gift->id}")
            ->assertOk()
            ->assertJsonCount(3, 'data')
            ->json('data');
        $this->assertEqualsCanonicalizing($requests->pluck('id')->all(), array_column($listed, 'id'));
        $this->assertSame(['donation'], array_values(array_unique(array_column($listed, 'type'))));
        $this->assertSame(['pending'], array_values(array_unique(array_column($listed, 'status'))));

        // She chooses the second person
        $this->postAction($requests[1], 'accept', $ane)->assertOk()->assertJsonPath('data.status', 'accepted');

        $this->assertBookIs($gift, 'reserved');
        $this->assertOfferIs($requests[0], 'rejected');
        $this->assertOfferIs($requests[2], 'rejected');
        $this->assertSame('offer_accepted', $this->notificationsOf($people[1])[0]['type']);
        $this->assertSame('offer_rejected', $this->notificationsOf($people[0])[0]['type']);
        $this->assertSame('offer_rejected', $this->notificationsOf($people[2])[0]['type']);

        // Now the list for that book only has the accepted one; the rejected ones are in the history
        $this->app['auth']->forgetGuards();
        $this->withToken($token)->getJson("/api/offers?inbox=received&book_id={$gift->id}")
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $requests[1]->id);
    }
}
