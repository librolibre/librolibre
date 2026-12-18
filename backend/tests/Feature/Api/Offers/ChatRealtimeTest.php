<?php

namespace Tests\Feature\Api\Offers;

use App\Events\MessageSent;
use App\Models\Book;
use App\Models\Message;
use App\Models\Offer;
use App\Models\User;
use App\Models\UserReport;
use Database\Seeders\OfferStatusSeeder;
use Illuminate\Broadcasting\BroadcastException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * The chat in real time (#69): every new message (a party's or a card) goes out as MessageSent through Reverb, on the
 * private channel offer.{id}, which only the two parties can subscribe to (POST /api/broadcasting/auth).
 * Only after the commit, and a Reverb that is down never breaks the request.
 */
class ChatRealtimeTest extends TestCase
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
        $this->offer = $this->makeOffer($this->mikel, Book::factory()->for($this->ane)->create(['title' => 'Patria']), offered: $offered);
    }

    /** Reverb as in production, with made-up keys and a port where nothing listens: nothing ever leaves the test. */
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

    private function subscribe(?User $user, string $channel): TestResponse
    {
        $this->app['auth']->forgetGuards();
        $request = $user === null ? $this : $this->withToken($user->createToken('test')->plainTextToken);

        return $request->postJson('/api/broadcasting/auth', ['socket_id' => '1234.5678', 'channel_name' => $channel]);
    }

    // ------------------------------------------------------------------ the event

    public function test_a_new_message_goes_out_on_the_offer_channel(): void
    {
        Event::fake([MessageSent::class]);

        $this->postAction($this->offer, 'messages', $this->mikel, ['body' => 'Hola'])->assertCreated();

        Event::assertDispatched(MessageSent::class, function (MessageSent $event) {
            $this->assertSame('private-offer.'.$this->offer->id, $event->broadcastOn()->name);
            $this->assertSame('MessageSent', $event->broadcastAs());

            // The same JSON as GET /messages, so the front end handles both the same way
            $data = $event->broadcastWith();
            $this->assertSame(['id', 'offer_id', 'type', 'payload', 'sender', 'body', 'created_at'], array_keys($data));
            $this->assertSame('Hola', $data['body']);
            $this->assertSame('Mikel', $data['sender']['username']);

            return true;
        });
        Event::assertDispatchedTimes(MessageSent::class, 1);
    }

    /** The cards for offer events go out too: the requester sees «aceptada» without reloading. */
    public function test_offer_event_cards_go_out_too(): void
    {
        Event::fake([MessageSent::class]);

        $this->postAction($this->offer, 'accept', $this->ane)->assertOk();

        Event::assertDispatched(MessageSent::class, fn (MessageSent $event) => $event->message->type === 'accepted'
            && $event->broadcastWith()['sender'] === null);
    }

    /** Nobody hears of a message that was rolled back. */
    public function test_nothing_goes_out_if_the_transaction_is_rolled_back(): void
    {
        Event::fake([MessageSent::class]);

        try {
            DB::transaction(function () {
                $this->offer->messages()->create(['type' => 'accepted']);
                throw new \RuntimeException('falla');
            });
        } catch (\RuntimeException) {
        }

        $this->assertSame(0, Message::count());
        Event::assertNotDispatched(MessageSent::class);
    }

    public function test_nothing_goes_out_when_the_message_is_refused(): void
    {
        Event::fake([MessageSent::class]);
        $this->offer->forceFill(['offer_status_id' => $this->statusId('cancelled')])->save();

        $this->postAction($this->offer, 'messages', $this->mikel, ['body' => 'Hola'])->assertConflict();

        Event::assertNotDispatched(MessageSent::class);
    }

    /** Reverb down: the message is saved and the request answers 201; the error is only logged (plan B: GET /messages). */
    public function test_reverb_down_does_not_break_sending(): void
    {
        $this->useReverb();
        Exceptions::fake();

        $this->postAction($this->offer, 'messages', $this->mikel, ['body' => 'Hola'])->assertCreated();

        $this->assertDatabaseHas('messages', ['offer_id' => $this->offer->id, 'body' => 'Hola']);
        Exceptions::assertReported(BroadcastException::class);
    }

    // ------------------------------------------------------------------ the private channel

    public function test_both_parties_can_subscribe(): void
    {
        $this->useReverb();

        $this->subscribe($this->mikel, 'private-offer.'.$this->offer->id)->assertOk()->assertJsonStructure(['auth']);
        $this->subscribe($this->ane, 'private-offer.'.$this->offer->id)->assertOk()->assertJsonStructure(['auth']);
    }

    public function test_someone_who_is_not_a_party_cannot_subscribe(): void
    {
        $this->useReverb();

        $this->subscribe(User::factory()->create(), 'private-offer.'.$this->offer->id)->assertForbidden();
    }

    /** Not even an admin with an open report: they read the chat to resolve it, they don't follow it live. */
    public function test_an_admin_cannot_subscribe(): void
    {
        $this->useReverb();
        $report = UserReport::factory()->create([
            'reporter_user_id' => $this->ane->id,
            'reported_user_id' => $this->mikel->id,
            'offer_id' => $this->offer->id,
        ]);

        $this->subscribe(User::factory()->admin()->create(), 'private-offer.'.$this->offer->id)->assertForbidden();
        $this->assertSame('open', $report->fresh()->status);
    }

    public function test_a_visitor_cannot_subscribe(): void
    {
        $this->useReverb();

        $this->subscribe(null, 'private-offer.'.$this->offer->id)->assertUnauthorized();
    }

    /** Being a party in one offer doesn't open another offer's channel. */
    public function test_each_offer_has_its_own_channel(): void
    {
        $this->useReverb();
        $other = $this->makeOffer(User::factory()->create(), Book::factory()->for($this->ane)->create());

        $this->subscribe($this->mikel, 'private-offer.'.$other->id)->assertForbidden();
    }
}
