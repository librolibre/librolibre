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
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Api\Offers\CreatesOffers;
use Tests\TestCase;

/**
 * php artisan offers:complete (#63, RN-11, CU-12 3a): only one party confirmed the delivery, so 3 days later the
 * exchange is completed anyway, and both are told.
 */
class CompleteOffersTest extends TestCase
{
    use CreatesOffers;
    use RefreshDatabase;

    private User $mikel;

    private User $ane;

    private Book $wanted;

    private Offer $offer;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(OfferStatusSeeder::class);
        $this->freezeSecond();

        $this->mikel = User::factory()->create(['username' => 'Mikel']);
        $this->ane = User::factory()->create(['username' => 'Ane']);
        $this->wanted = Book::factory()->for($this->ane)->status('reserved')->create(['title' => 'Patria']);
        $offered = Book::factory()->for($this->mikel)->status('reserved')->create();
        $this->offer = $this->makeOffer($this->mikel, $this->wanted, 'accepted', 'trade', $offered);
    }

    private function complete(int $expected): void
    {
        $this->artisan('offers:complete')->expectsOutput("Intercambios completados: {$expected}.")->assertSuccessful();
    }

    #[DataProvider('whoConfirmed')]
    public function test_completes_it_three_days_after_the_only_confirmation(bool $requester): void
    {
        $this->postAction($this->offer, 'confirm-delivery', $requester ? $this->mikel : $this->ane)->assertOk();
        $this->travel(3)->days();

        $this->complete(1);

        $this->assertOfferIs($this->offer, 'completed');
        $this->assertBookIs($this->wanted, 'delivered');
        $this->assertBookIs($this->offer->offeredBook, 'delivered');
        // The other one still hasn't confirmed, and the card says why it was completed
        $this->assertNull($requester ? $this->offer->fresh()->owner_confirmed_at : $this->offer->fresh()->requester_confirmed_at);
        $this->assertSame(['reason' => 'auto_completed'], Message::where('type', 'completed')->sole()->payload);
        $text = 'El intercambio de «Patria» se ha completado: pasaron 3 días desde la primera confirmación. Ya puedes valorar a ';
        $this->assertContains($text.'Ane.', array_column($this->notificationsOf($this->mikel), 'text'));
        $this->assertContains($text.'Mikel.', array_column($this->notificationsOf($this->ane), 'text'));
    }

    public static function whoConfirmed(): array
    {
        return ['the requester' => [true], 'the owner' => [false]];
    }

    public function test_not_before_the_three_days(): void
    {
        $this->postAction($this->offer, 'confirm-delivery', $this->mikel)->assertOk();
        $this->travel(3)->days();
        $this->travel(-1)->seconds();

        $this->complete(0);

        $this->assertOfferIs($this->offer, 'accepted');
    }

    /** With no confirmation at all nothing happens, however long it takes. */
    public function test_without_confirmations_it_stays_accepted(): void
    {
        $this->travel(30)->days();

        $this->complete(0);

        $this->assertOfferIs($this->offer, 'accepted');
    }

    /** Cancelled after one confirmed, or completed by both: nothing to do, and running it again does nothing either. */
    public function test_leaves_the_rest_alone(): void
    {
        $this->postAction($this->offer, 'confirm-delivery', $this->mikel);
        $this->postAction($this->offer, 'cancel', $this->ane)->assertOk();
        $this->travel(4)->days();

        $this->complete(0);

        $this->assertOfferIs($this->offer, 'cancelled');
        $this->assertBookIs($this->wanted, 'available');
    }

    public function test_it_is_scheduled_every_hour(): void
    {
        $event = collect(app(Schedule::class)->events())
            ->first(fn (Event $event) => str_contains((string) $event->command, 'offers:complete'));

        $this->assertNotNull($event);
        $this->assertSame('0 * * * *', $event->expression);
        $this->assertTrue($event->onOneServer);
    }
}
