<?php

namespace Tests\Feature\Api\Offers;

use App\Models\Book;
use App\Models\Offer;
use App\Models\OfferStatus;
use App\Models\User;
use Illuminate\Testing\TestResponse;

/**
 * For the offer tests that start from offers already in the database (#65 and later).
 * The test class must seed OfferStatusSeeder.
 */
trait CreatesOffers
{
    private function statusId(string $code): int
    {
        return OfferStatus::where('code', $code)->value('id');
    }

    /**
     * An offer from $requester for $requested, in $status.
     * A trade offers $offered, or a new book of the requester when it is null; a donation offers nothing.
     *
     * @param  array<string, mixed>  $attributes  Extra columns (last_read_at, confirmed_at, updated_at…)
     */
    private function makeOffer(
        User $requester,
        Book $requested,
        string $status = 'pending',
        string $type = 'trade',
        ?Book $offered = null,
        array $attributes = [],
    ): Offer {
        $factory = $type === 'donation' ? Offer::factory()->donation() : Offer::factory();

        return $factory->create([
            'requester_id' => $requester->id,
            'book_requested_id' => $requested->id,
            ...($offered !== null ? ['book_offered_id' => $offered->id] : []),
            'offer_status_id' => $this->statusId($status),
            ...$attributes,
        ]);
    }

    /**
     * POST /api/offers/{offer}/{action} as $user (accept, reject, counteroffer…).
     *
     * @param  array<string, mixed>  $body
     */
    private function postAction(Offer|int $offer, string $action, User $user, array $body = []): TestResponse
    {
        $id = $offer instanceof Offer ? $offer->id : $offer;

        // Authentication necessary after each request because if not the guard keeps the user of the previous request
        $this->app['auth']->forgetGuards();

        return $this->withToken($user->createToken('test')->plainTextToken)->postJson("/api/offers/{$id}/{$action}", $body);
    }

    private function assertOfferIs(Offer $offer, string $status): void
    {
        $this->assertDatabaseHas('offers', ['id' => $offer->id, 'offer_status_id' => $this->statusId($status)]);
    }

    private function assertBookIs(Book $book, string $status): void
    {
        $this->assertDatabaseHas('books', ['id' => $book->id, 'status' => $status]);
    }

    /**
     * The notifications $user received, as their data arrays (type, text, link).
     *
     * @return list<array<string, mixed>>
     */
    private function notificationsOf(User $user): array
    {
        return $user->notifications()->get()->pluck('data')->all();
    }
}
