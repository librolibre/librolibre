<?php

namespace Tests\Feature\Api\Offers;

use App\Models\Book;
use App\Models\Offer;
use App\Models\OfferStatus;
use App\Models\User;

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
}
