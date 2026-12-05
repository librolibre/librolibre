<?php

namespace Tests\Feature\Api\Users;

use App\Models\Book;
use App\Models\Offer;
use App\Models\OfferStatus;
use App\Models\Rating;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * GET /users/{user}/ratings (#49, RF-18) and the rating on the public profile.
 *
 * A rating is published once BOTH people in the exchange have rated each other (RN-13): until then
 * nobody sees it, not in the list and not in the average either (it could be worked out from the change).
 */
class UserRatingsTest extends TestCase
{
    use RefreshDatabase;

    private User $ane;

    protected function setUp(): void
    {
        parent::setUp();

        $this->ane = User::factory()->create(['username' => 'Ane']);
    }

    /** A completed exchange: $requester asked for a book of $owner and got it. */
    private function exchange(User $owner, User $requester): Offer
    {
        return Offer::factory()->create([
            'requester_id' => $requester->id,
            'book_requested_id' => Book::factory()->for($owner)->status('delivered')->create()->id,
            'offer_status_id' => OfferStatus::firstOrCreate(['code' => 'completed'], ['name' => 'Completada'])->id,
        ]);
    }

    /** @param  array<string, mixed>  $attributes */
    private function rate(Offer $offer, User $rater, User $rated, int $score, array $attributes = []): Rating
    {
        return Rating::factory()->create([
            'offer_id' => $offer->id,
            'user_rater_id' => $rater->id,
            'user_rated_id' => $rated->id,
            'score' => $score,
            ...$attributes,
        ]);
    }

    /** An exchange where both rated: $partner's rating of Ane is published. Returns it. */
    private function publishedRatingOfAne(int $score, array $attributes = []): Rating
    {
        $partner = User::factory()->create();
        $offer = $this->exchange($this->ane, $partner);
        $rating = $this->rate($offer, $partner, $this->ane, $score, $attributes);
        $this->rate($offer, $this->ane, $partner, 5);

        return $rating;
    }

    /** An exchange where only the partner has rated Ane: not published yet. */
    private function unpublishedRatingOfAne(int $score): Rating
    {
        $partner = User::factory()->create();

        return $this->rate($this->exchange($this->ane, $partner), $partner, $this->ane, $score);
    }

    // ------------------------------------------------------------------
    // The list
    // ------------------------------------------------------------------

    /** Only the published ratings Ane received: not the pending one, and not the ones she gave. */
    public function test_lists_only_published_ratings_received(): void
    {
        $published = $this->publishedRatingOfAne(4, ['comment' => 'Todo perfecto, muy amable.']);
        $this->unpublishedRatingOfAne(1);

        $response = $this->getJson("/api/users/{$this->ane->id}/ratings")->assertOk();

        $this->assertSame([$published->id], $response->json('data.*.id'));
        $response->assertJsonPath('data.0.offer_id', $published->offer_id)
            ->assertJsonPath('data.0.rater.id', $published->user_rater_id)
            ->assertJsonPath('data.0.score', 4)
            ->assertJsonPath('data.0.comment', 'Todo perfecto, muy amable.')
            ->assertJsonPath('data.0.is_published', true);
        $this->assertArrayHasKey('username', $response->json('data.0.rater'));
        $this->assertArrayHasKey('photo_url', $response->json('data.0.rater'));
        $this->assertNotNull($response->json('data.0.created_at'));
    }

    /** The newest first. */
    public function test_newest_first(): void
    {
        $older = $this->publishedRatingOfAne(3, ['created_at' => now()->subDays(2)]);
        $newer = $this->publishedRatingOfAne(5, ['created_at' => now()->subDay()]);

        $ids = $this->getJson("/api/users/{$this->ane->id}/ratings")->assertOk()->json('data.*.id');

        $this->assertSame([$newer->id, $older->id], $ids);
    }

    /** 20 per page. */
    public function test_paginates_by_twenty(): void
    {
        for ($i = 0; $i < 21; $i++) {
            $this->publishedRatingOfAne(5);
        }

        $response = $this->getJson("/api/users/{$this->ane->id}/ratings?page=2")->assertOk();

        $this->assertCount(1, $response->json('data'));
        $this->assertSame(21, $response->json('meta.total'));
        $this->assertSame(20, $response->json('meta.per_page'));
    }

    /** No published ratings yet: an empty list, not a 404. */
    public function test_no_ratings_is_an_empty_list(): void
    {
        $this->getJson("/api/users/{$this->ane->id}/ratings")
            ->assertOk()
            ->assertJsonPath('data', []);
    }

    // ------------------------------------------------------------------
    // Who can see it (the same as the profile)
    // ------------------------------------------------------------------

    /** A user that doesn't exist, or a deleted account: 404. */
    public function test_missing_or_deleted_user_is_404(): void
    {
        $this->getJson('/api/users/999999/ratings')->assertNotFound();

        $this->ane->forceFill(['status' => 'deleted'])->save();
        $this->getJson("/api/users/{$this->ane->id}/ratings")->assertNotFound();
    }

    /** Whoever Ane has blocked gets 404 on her ratings, as on her profile (#73). */
    public function test_blocked_user_cannot_see_the_ratings_of_who_blocked_them(): void
    {
        $me = User::factory()->create();
        $this->ane->blockedUsers()->attach($me);

        $this->withToken($me->createToken('test')->plainTextToken)
            ->getJson("/api/users/{$this->ane->id}/ratings")
            ->assertNotFound();
    }

    // ------------------------------------------------------------------
    // The rating on the profile and on the books (RN-13)
    // ------------------------------------------------------------------

    /** The profile's average and count only use published ratings: the pending 1 doesn't count. */
    public function test_profile_counts_only_published_ratings(): void
    {
        $this->publishedRatingOfAne(4);
        $this->publishedRatingOfAne(5);
        $this->unpublishedRatingOfAne(1);

        $this->getJson("/api/users/{$this->ane->id}")
            ->assertOk()
            ->assertJsonPath('data.average_rating', 4.5)
            ->assertJsonPath('data.ratings_count', 2);
    }

    /** Only pending ratings: no average yet (null) and a count of 0. */
    public function test_profile_without_published_ratings(): void
    {
        $this->unpublishedRatingOfAne(1);

        $this->getJson("/api/users/{$this->ane->id}")
            ->assertOk()
            ->assertJsonPath('data.average_rating', null)
            ->assertJsonPath('data.ratings_count', 0);
    }

    /** The owner shown with a book (catalogue, detail page, my books) uses the same published ratings. */
    public function test_book_owner_counts_only_published_ratings(): void
    {
        $this->publishedRatingOfAne(4);
        $this->unpublishedRatingOfAne(1);
        // The exchanges also create the partners' books: search for Ane's by its title
        $book = Book::factory()->for($this->ane)->create(['title' => 'Libro de Ane']);

        $this->getJson('/api/catalog?q='.urlencode('Libro de Ane'))
            ->assertOk()
            ->assertJsonPath('data.0.id', $book->id)
            ->assertJsonPath('data.0.owner.average_rating', 4)
            ->assertJsonPath('data.0.owner.ratings_count', 1);

        $this->getJson("/api/books/{$book->id}")
            ->assertOk()
            ->assertJsonPath('data.owner.average_rating', 4)
            ->assertJsonPath('data.owner.ratings_count', 1);

        $this->withToken($this->ane->createToken('test')->plainTextToken)
            ->getJson('/api/me/books')
            ->assertOk()
            ->assertJsonPath('data.0.owner.average_rating', 4)
            ->assertJsonPath('data.0.owner.ratings_count', 1);
    }
}
