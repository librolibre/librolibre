<?php

namespace Tests\Feature\Api\Notifications;

use App\Events\NotificationReceived;
use App\Models\Book;
use App\Models\Offer;
use App\Models\User;
use App\Notifications\OfferReceived;
use Database\Seeders\OfferStatusSeeder;
use Illuminate\Broadcasting\BroadcastException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Testing\TestResponse;
use Tests\Feature\Api\Offers\CreatesOffers;
use Tests\TestCase;

/**
 * Live notifications (#67): each one saved also goes out as NotificationReceived on its owner's private channel
 * user.{id}. Only after the commit, and a Reverb that is down never breaks the action that caused it.
 */
class NotificationsRealtimeTest extends TestCase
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
        $offered = Book::factory()->for($this->mikel)->status('locked')->create();
        $this->offer = $this->makeOffer($this->mikel, Book::factory()->for($this->ane)->create(), offered: $offered);
    }

    /** Reverb with made-up keys and a port where nothing listens: nothing ever leaves the test. */
    private function useReverb(): void
    {
        config([
            'broadcasting.default' => 'reverb',
            'broadcasting.connections.reverb.key' => 'test-key',
            'broadcasting.connections.reverb.secret' => 'test-secret',
            'broadcasting.connections.reverb.app_id' => '1',
            'broadcasting.connections.reverb.options.host' => '127.0.0.1',
            'broadcasting.connections.reverb.options.port' => 1,
            'broadcasting.connections.reverb.options.scheme' => 'http',
            'broadcasting.connections.reverb.options.useTLS' => false,
        ]);

        // The channels were registered on the test connection (null) when the app booted: again, on Reverb
        require base_path('routes/channels.php');
    }

    private function subscribe(User $user, User $owner): TestResponse
    {
        $this->app['auth']->forgetGuards();

        return $this->withToken($user->createToken('test')->plainTextToken)
            ->postJson('/api/broadcasting/auth', ['socket_id' => '1234.5678', 'channel_name' => 'private-user.'.$owner->id]);
    }

    /** Accepting notifies the requester, and only them, with the same JSON as GET /notifications. */
    public function test_a_notification_goes_out_on_its_owners_channel(): void
    {
        Event::fake([NotificationReceived::class]);

        $this->postAction($this->offer, 'accept', $this->ane)->assertOk();

        Event::assertDispatchedTimes(NotificationReceived::class, 1);
        $this->app['auth']->forgetGuards();
        $listed = $this->withToken($this->mikel->createToken('test')->plainTextToken)->getJson('/api/notifications')->json('data.0');
        Event::assertDispatched(NotificationReceived::class, function (NotificationReceived $event) use ($listed) {
            $this->assertSame('private-user.'.$this->mikel->id, $event->broadcastOn()->name);
            $this->assertSame('NotificationReceived', $event->broadcastAs());
            $this->assertEquals($listed, json_decode(json_encode($event->broadcastWith()), true));
            $this->assertSame('offer_accepted', $listed['type']);

            return true;
        });
    }

    /** A second message in an unread chat creates no notification, so the bell doesn't go up again either. */
    public function test_a_chat_goes_out_once_until_it_is_read(): void
    {
        Event::fake([NotificationReceived::class]);

        $this->postAction($this->offer, 'messages', $this->mikel, ['body' => 'Uno'])->assertCreated();
        $this->postAction($this->offer, 'messages', $this->mikel, ['body' => 'Dos'])->assertCreated();

        Event::assertDispatchedTimes(NotificationReceived::class, 1);
    }

    public function test_nothing_goes_out_if_the_transaction_is_rolled_back(): void
    {
        Event::fake([NotificationReceived::class]);

        try {
            DB::transaction(function () {
                $this->ane->notify(new OfferReceived($this->offer));
                throw new \RuntimeException('falla');
            });
        } catch (\RuntimeException) {
        }

        $this->assertSame(0, $this->ane->notifications()->count());
        Event::assertNotDispatched(NotificationReceived::class);
    }

    /** Reverb down: the offer is accepted and the notification saved all the same; the error is only logged. */
    public function test_reverb_down_does_not_break_accepting_an_offer(): void
    {
        $this->useReverb();
        Exceptions::fake();

        $this->postAction($this->offer, 'accept', $this->ane)->assertOk();

        $this->assertOfferIs($this->offer, 'accepted');
        $this->assertSame(1, $this->mikel->notifications()->count());
        Exceptions::assertReported(BroadcastException::class);
    }

    public function test_only_i_can_subscribe_to_my_channel(): void
    {
        $this->useReverb();

        $this->subscribe($this->ane, $this->ane)->assertOk()->assertJsonStructure(['auth']);
        $this->subscribe($this->mikel, $this->ane)->assertForbidden();
        $this->subscribe(User::factory()->admin()->create(), $this->ane)->assertForbidden();
    }
}
