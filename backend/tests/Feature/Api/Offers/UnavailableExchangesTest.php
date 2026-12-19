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
 * A book or a person is gone, so the exchanges they were in are cancelled (#182): an admin hides the book (RN-18), its
 * owner withdraws it, or the account is suspended (RN-17) or deleted (RN-16). The other party's book is free again, and
 * they are told it is no longer available, but not why. If someone has confirmed the delivery, it isn't cancelled.
 */
class UnavailableExchangesTest extends TestCase
{
    use CreatesOffers;
    use RefreshDatabase;

    private User $admin;

    /** Ane is the one who is gone (or her book); Mikel, the other party. */
    private User $ane;

    private User $mikel;

    private Book $anes;

    private Book $mikels;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(OfferStatusSeeder::class);

        $this->admin = User::factory()->admin()->create();
        $this->ane = User::factory()->create(['username' => 'Ane']);
        $this->mikel = User::factory()->create(['username' => 'Mikel']);
        $this->anes = Book::factory()->for($this->ane)->create(['title' => 'Patria']);
        $this->mikels = Book::factory()->for($this->mikel)->create(['title' => 'Rayuela']);
    }

    /** One of the four ways for Ane or her book to be gone. */
    private function makeUnavailable(string $how): TestResponse
    {
        $this->app['auth']->forgetGuards();
        $as = fn (User $user) => $this->withToken($user->createToken('test')->plainTextToken);

        return match ($how) {
            'hide' => $as($this->admin)->postJson("/api/admin/books/{$this->anes->id}/hide", ['reason' => 'Contenido prohibido', 'confirm_cancellation' => true]),
            'withdraw' => $as($this->ane)->deleteJson("/api/books/{$this->anes->id}"),
            'suspend' => $as($this->admin)->postJson("/api/admin/users/{$this->ane->id}/suspend", ['reason' => 'Insultos']),
            'delete' => $as($this->ane)->deleteJson('/api/me'),
        };
    }

    /** Mikel asks Ane for her book, or Ane asks Mikel for his: one book is requested and the other offered. */
    private function exchange(bool $aneIsOwner, string $status, array $attributes = []): Offer
    {
        [$requester, $requested, $offered] = $aneIsOwner
            ? [$this->mikel, $this->anes, $this->mikels]
            : [$this->ane, $this->mikels, $this->anes];

        $offered->forceFill(['status' => $status === 'accepted' ? 'reserved' : 'locked'])->save();
        if ($status === 'accepted') {
            $requested->forceFill(['status' => 'reserved'])->save();
        }

        return $this->makeOffer($requester, $requested, $status, 'trade', $offered, $attributes);
    }

    // ------------------------------------------------------------------ cancelled

    #[DataProvider('cases')]
    public function test_the_exchange_is_cancelled_and_the_other_party_told(string $how, bool $aneIsOwner, string $status, string $bookAfter): void
    {
        $offer = $this->exchange($aneIsOwner, $status);

        $this->makeUnavailable($how)->assertSuccessful();

        $this->assertOfferIs($offer, 'cancelled');
        $this->assertBookIs($this->mikels, 'available');
        $this->assertBookIs($this->anes, $bookAfter);
        $this->assertSame([[
            'type' => 'offer_cancelled',
            'text' => '«Patria» ya no está disponible, así que la solicitud se ha cancelado.',
            'link' => ['resource' => 'offer', 'id' => $offer->id],
        ]], $this->notificationsOf($this->mikel));
        $card = Message::sole();
        $this->assertSame(['cancelled', ['reason' => 'unavailable']], [$card->type, $card->payload]);
        // Ane isn't told about the offer: she did it herself, or gets the admin's reason (book_hidden)
        $this->assertNotContains('offer_cancelled', array_column($this->notificationsOf($this->ane), 'type'));
    }

    public static function cases(): array
    {
        $after = ['hide' => 'hidden', 'withdraw' => 'withdrawn', 'suspend' => 'available', 'delete' => 'withdrawn'];
        $cases = [];
        foreach ($after as $how => $bookAfter) {
            foreach (['pending', 'counteroffer', 'accepted'] as $status) {
                // A reserved book can't be withdrawn (409 BOOK_RESERVED)
                if ($how === 'withdraw' && $status === 'accepted') {
                    continue;
                }
                $cases["{$how}, {$status}, she is the owner"] = [$how, true, $status, $bookAfter];
                $cases["{$how}, {$status}, she is the requester"] = [$how, false, $status, $bookAfter];
            }
        }

        return $cases;
    }

    /** Ane asked Mikel for a gift and is gone: he wasn't receiving any book, so it only says it was cancelled. */
    public function test_a_donation_request(): void
    {
        $gift = Book::factory()->for($this->mikel)->donation()->create(['title' => 'Momo']);
        $offer = $this->makeOffer($this->ane, $gift, type: 'donation');

        $this->makeUnavailable('suspend')->assertOk();

        $this->assertOfferIs($offer, 'cancelled');
        $this->assertSame(['La solicitud de «Momo» se ha cancelado.'], array_column($this->notificationsOf($this->mikel), 'text'));
    }

    /** Everyone who had asked for it, each with their own notification. */
    public function test_every_request_for_the_book_is_cancelled(): void
    {
        $leire = User::factory()->create();
        $offers = [$this->exchange(true, 'pending'), $this->makeOffer($leire, $this->anes)];

        $this->makeUnavailable('hide')->assertOk();

        foreach ($offers as $offer) {
            $this->assertOfferIs($offer, 'cancelled');
        }
        $this->assertCount(1, $this->notificationsOf($this->mikel));
        $this->assertCount(1, $this->notificationsOf($leire));
    }

    // ------------------------------------------------------------------ left alone

    /** Hiding or withdrawing a book only touches that book's exchanges; suspending, all of the person's. */
    #[DataProvider('scopes')]
    public function test_what_is_cancelled(string $how, string $herOtherBooksOffer): void
    {
        $other = $this->makeOffer($this->mikel, Book::factory()->for($this->ane)->create());
        $completed = $this->makeOffer($this->mikel, Book::factory()->for($this->ane)->status('delivered')->create(), 'completed');
        $notHers = $this->makeOffer(User::factory()->create(), $this->mikels);

        $this->makeUnavailable($how)->assertSuccessful();

        $this->assertOfferIs($other, $herOtherBooksOffer);
        $this->assertOfferIs($completed, 'completed');
        $this->assertOfferIs($notHers, 'pending');
    }

    public static function scopes(): array
    {
        return [['hide', 'pending'], ['withdraw', 'pending'], ['suspend', 'cancelled'], ['delete', 'cancelled']];
    }

    /** The books have changed hands: it isn't cancelled (it would publish a book Mikel no longer has), RN-11 completes it. */
    #[DataProvider('confirmations')]
    public function test_not_cancelled_once_someone_confirmed_the_delivery(string $how, string $confirmedBy): void
    {
        $this->freezeSecond();
        $offer = $this->exchange(true, 'accepted', [$confirmedBy => now()]);

        $this->makeUnavailable($how)->assertSuccessful();

        $this->assertOfferIs($offer, 'accepted');
        $this->assertBookIs($this->mikels, 'reserved');
        $this->assertSame([], $this->notificationsOf($this->mikel));

        $this->travel(Offer::DELIVERY_DAYS)->days();
        $this->artisan('offers:complete')->assertSuccessful();
        $this->assertOfferIs($offer, 'completed');
        $this->assertBookIs($this->mikels, 'delivered');
    }

    public static function confirmations(): array
    {
        return [
            ['hide', 'owner_confirmed_at'], ['suspend', 'owner_confirmed_at'], ['delete', 'owner_confirmed_at'],
            ['suspend', 'requester_confirmed_at'],
        ];
    }

    /** Pausing is temporary: the requests wait, and the owner can resume the book. */
    public function test_pausing_a_book_cancels_nothing(): void
    {
        $offer = $this->makeOffer($this->mikel, $this->anes);

        $this->withToken($this->ane->createToken('test')->plainTextToken)->postJson("/api/books/{$this->anes->id}/pause")->assertOk();

        $this->assertOfferIs($offer, 'pending');
    }

    // ------------------------------------------------------------------ all or nothing

    #[DataProvider('allWays')]
    public function test_nothing_changes_if_cancelling_fails(string $how): void
    {
        $offer = $this->exchange(true, 'pending');
        Message::creating(fn () => throw new \RuntimeException('falla'));

        $this->makeUnavailable($how)->assertInternalServerError();

        $this->assertOfferIs($offer, 'pending');
        $this->assertBookIs($this->anes, 'available');
        $this->assertBookIs($this->mikels, 'locked');
        $this->assertSame('active', $this->ane->fresh()->status);
        $this->assertSame('Ane', $this->ane->fresh()->username);
    }

    public static function allWays(): array
    {
        return [['hide'], ['withdraw'], ['suspend'], ['delete']];
    }
}
