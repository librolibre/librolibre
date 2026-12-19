<?php

namespace Tests\Feature\Api\Ratings;

use App\Models\Book;
use App\Models\Message;
use App\Models\Offer;
use App\Models\Rating;
use App\Models\User;
use Database\Seeders\OfferStatusSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Api\Offers\CreatesOffers;
use Tests\TestCase;

/**
 * POST /offers/{offer}/rating (#71, RF-30, RF-31, CU-14), and can_rate in the offer.
 * Only in a completed exchange and once per party (RN-12); nobody sees a rating until both have rated (RN-13).
 * Not a party: 404. An admin: 403.
 */
class RateExchangeTest extends TestCase
{
    use CreatesOffers;
    use RefreshDatabase;

    private User $mikel;

    private User $ane;

    private Offer $offer;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(OfferStatusSeeder::class);

        $this->mikel = User::factory()->create(['username' => 'Mikel']);
        $this->ane = User::factory()->create(['username' => 'Ane']);
        $this->offer = $this->completedOffer();
    }

    private function completedOffer(): Offer
    {
        return $this->makeOffer(
            $this->mikel,
            Book::factory()->for($this->ane)->status('delivered')->create(['title' => 'Patria']),
            'completed',
        );
    }

    /** @param  array<string, mixed>  $data */
    private function rate(User $user, array $data = ['score' => 5]): TestResponse
    {
        return $this->postAction($this->offer, 'rating', $user, $data);
    }

    private function getAs(User $user, string $url): TestResponse
    {
        $this->app['auth']->forgetGuards();

        return $this->withToken($user->createToken('test')->plainTextToken)->getJson('/api/'.$url)->assertOk();
    }

    // ------------------------------------------------------------------ who and when

    public function test_visitor_gets_401(): void
    {
        $this->postJson("/api/offers/{$this->offer->id}/rating", ['score' => 5])->assertUnauthorized();
    }

    public function test_only_the_two_parties_can_rate(): void
    {
        $this->rate(User::factory()->create())->assertNotFound();
        $this->rate(User::factory()->admin()->create())->assertForbidden();
        $this->assertDatabaseCount('ratings', 0);
    }

    #[DataProvider('notCompleted')]
    public function test_only_a_completed_exchange_can_be_rated(string $status): void
    {
        $this->offer->forceFill(['offer_status_id' => $this->statusId($status)])->save();

        $this->rate($this->mikel)->assertConflict()->assertJsonPath('code', 'INVALID_STATUS');
        $this->assertDatabaseCount('ratings', 0);
    }

    public static function notCompleted(): array
    {
        return [['pending'], ['counteroffer'], ['accepted'], ['rejected'], ['cancelled']];
    }

    public function test_rating_twice_gets_409_and_keeps_the_first(): void
    {
        $this->rate($this->mikel, ['score' => 4])->assertCreated();

        $this->rate($this->mikel, ['score' => 1])->assertConflict()->assertJsonPath('code', 'ALREADY_RATED');

        $this->assertSame([4], Rating::pluck('score')->all());
    }

    /** Two exchanges between the same people are two ratings. */
    public function test_each_exchange_has_its_own_rating(): void
    {
        $this->rate($this->mikel)->assertCreated();
        $this->offer = $this->completedOffer();

        $this->rate($this->mikel)->assertCreated();
    }

    /** @param  array<string, mixed>  $data */
    #[DataProvider('invalidData')]
    public function test_invalid_data_gets_422(array $data, string $field): void
    {
        $this->rate($this->mikel, $data)->assertUnprocessable()->assertJsonValidationErrors($field);
        $this->assertDatabaseCount('ratings', 0);
    }

    public static function invalidData(): array
    {
        return [
            'zero' => [['score' => 0], 'score'],
            'six' => [['score' => 6], 'score'],
            'half a star' => [['score' => 4.5], 'score'],
            'no score' => [['comment' => 'Bien'], 'score'],
            'comment too long' => [['score' => 5, 'comment' => str_repeat('a', 501)], 'comment'],
        ];
    }

    // ------------------------------------------------------------------ published when both have rated (RN-13)

    public function test_the_first_rating_stays_hidden(): void
    {
        $this->rate($this->mikel, ['score' => 4, 'comment' => '  Muy amable.  '])->assertCreated()
            ->assertExactJsonStructure(['data' => ['id', 'offer_id', 'rater' => ['id', 'username', 'photo_url'], 'score', 'comment', 'is_published', 'created_at']])
            ->assertJsonPath('data.rater.username', 'Mikel')
            ->assertJsonPath('data.score', 4)
            ->assertJsonPath('data.comment', 'Muy amable.')
            ->assertJsonPath('data.is_published', false);

        $this->assertDatabaseHas('ratings', ['offer_id' => $this->offer->id, 'user_rater_id' => $this->mikel->id, 'user_rated_id' => $this->ane->id]);
        $this->getAs($this->ane, "users/{$this->ane->id}/ratings")->assertJsonCount(0, 'data');
        $this->getAs($this->mikel, "users/{$this->ane->id}")->assertJsonPath('data.average_rating', null);
        $this->assertDatabaseCount('notifications', 0);
        // The chat says someone has rated, but not the score
        $card = Message::sole();
        $this->assertSame(['rated', null, null], [$card->type, $card->payload, $card->body]);
    }

    /** The second one publishes both: they appear in the lists and averages, and each party is told theirs. */
    public function test_the_second_rating_publishes_both(): void
    {
        $this->rate($this->mikel, ['score' => 4])->assertCreated();

        $this->rate($this->ane, ['score' => 1, 'comment' => 'Llegó tarde.'])->assertCreated()->assertJsonPath('data.is_published', true);

        $this->getAs($this->mikel, "users/{$this->ane->id}/ratings")->assertJsonPath('data.0.score', 4);
        // assertEquals: JSON has one number type, so 4.0 comes back as 4
        $ane = $this->getAs($this->mikel, "users/{$this->ane->id}");
        $this->assertEquals([4, 1, 1], [$ane->json('data.average_rating'), $ane->json('data.ratings_count'), $ane->json('data.exchanges_count')]);
        $mikel = $this->getAs($this->ane, "users/{$this->mikel->id}");
        $this->assertEquals([1, 1, 1], [$mikel->json('data.average_rating'), $mikel->json('data.ratings_count'), $mikel->json('data.exchanges_count')]);

        $this->assertSame([[
            'type' => 'rating_published',
            'text' => 'Mikel te ha valorado con 4 estrellas por el intercambio de «Patria».',
            'link' => ['resource' => 'profile', 'id' => $this->ane->id],
        ]], $this->notificationsOf($this->ane));
        $this->assertSame([[
            'type' => 'rating_published',
            'text' => 'Ane te ha valorado con 1 estrella por el intercambio de «Patria».',
            'link' => ['resource' => 'profile', 'id' => $this->mikel->id],
        ]], $this->notificationsOf($this->mikel));
    }

    // ------------------------------------------------------------------ can_rate

    /** In the list and in the detail: until I rate, whatever the other one does. */
    public function test_can_rate_until_i_have_rated(): void
    {
        $canRate = fn (User $user) => [
            $this->getAs($user, 'offers?inbox=history')->json('data.0.can_rate'),
            $this->getAs($user, "offers/{$this->offer->id}")->json('data.can_rate'),
        ];
        $this->assertSame([true, true], $canRate($this->mikel));

        $this->rate($this->mikel)->assertCreated();

        $this->assertSame([false, false], $canRate($this->mikel));
        $this->assertSame([true, true], $canRate($this->ane));
    }

    public function test_cannot_rate_if_not_completed_or_only_looking(): void
    {
        $this->getAs(User::factory()->admin()->create(), "offers/{$this->offer->id}")->assertJsonPath('data.can_rate', false);

        $this->offer->forceFill(['offer_status_id' => $this->statusId('accepted')])->save();
        $this->getAs($this->mikel, "offers/{$this->offer->id}")->assertJsonPath('data.can_rate', false);
    }

    /** can_rate comes in the list's own query, not in one per offer. */
    public function test_the_list_does_not_query_ratings_per_offer(): void
    {
        $this->completedOffer();
        $this->completedOffer();
        DB::enableQueryLog();

        $this->getAs($this->mikel, 'offers?inbox=history')->assertJsonCount(3, 'data');

        $perOffer = collect(DB::getQueryLog())->filter(fn ($query) => str_starts_with($query['query'], 'select exists') && str_contains($query['query'], '"ratings"'));
        $this->assertCount(0, $perOffer);
    }
}
