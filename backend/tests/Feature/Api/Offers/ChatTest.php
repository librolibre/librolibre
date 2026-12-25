<?php

namespace Tests\Feature\Api\Offers;

use App\Models\Book;
use App\Models\Message;
use App\Models\Offer;
use App\Models\User;
use App\Models\UserReport;
use App\Notifications\MessageReceived;
use Database\Seeders\OfferStatusSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * The chat of an offer (#69, RF-28, RF-29, CU-13): GET/POST /offers/{offer}/messages and POST /offers/{offer}/messages/read.
 *
 * Only the two parties write and mark as read. An admin can read a chat only while its offer has an open report
 * (403 otherwise, and always for writing or marking as read). Anyone else: 404.
 * Rejected or cancelled (also expired): 409 CHAT_READ_ONLY (RN-14). A block either way: 409 USER_BLOCKED (RN-15).
 * The other party gets one message_received notification, not one per message, until they read the chat.
 */
class ChatTest extends TestCase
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
        $wanted = Book::factory()->for($this->ane)->create(['title' => 'Cien años de soledad']);
        $this->offer = $this->makeOffer($this->mikel, $wanted);
    }

    private function getMessages(User $user, string $query = ''): TestResponse
    {
        $this->app['auth']->forgetGuards();

        return $this->withToken($user->createToken('test')->plainTextToken)->getJson("/api/offers/{$this->offer->id}/messages{$query}");
    }

    private function send(User $user, mixed $body = 'Hola, ¿cuándo quedamos?'): TestResponse
    {
        return $this->postAction($this->offer, 'messages', $user, ['body' => $body]);
    }

    private function markRead(User $user): TestResponse
    {
        return $this->postAction($this->offer, 'messages/read', $user);
    }

    private function unreadFor(User $user): int
    {
        $this->app['auth']->forgetGuards();

        return $this->withToken($user->createToken('test')->plainTextToken)
            ->getJson("/api/offers/{$this->offer->id}")->assertOk()->json('data.unread_messages');
    }

    private function messageNotificationsOf(User $user)
    {
        return $user->notifications()->where('type', MessageReceived::class);
    }

    // ------------------------------------------------------------------ who

    public function test_visitor_gets_401(): void
    {
        $this->getJson("/api/offers/{$this->offer->id}/messages")->assertUnauthorized();
        $this->postJson("/api/offers/{$this->offer->id}/messages", ['body' => 'Hola'])->assertUnauthorized();
    }

    public function test_someone_who_is_not_a_party_gets_404(): void
    {
        $outsider = User::factory()->create();

        $this->getMessages($outsider)->assertNotFound();
        $this->send($outsider)->assertNotFound();
        $this->markRead($outsider)->assertNotFound();
        $this->assertDatabaseCount('messages', 0);
    }

    /** A report about $reported, from the other party, made from this offer's chat (or $offer's). */
    private function report(string $status = 'open', ?Offer $offer = null): UserReport
    {
        $report = UserReport::factory()->create([
            'reporter_user_id' => $this->ane->id,
            'reported_user_id' => $this->mikel->id,
            'offer_id' => ($offer ?? $this->offer)->id,
        ]);
        $report->forceFill(['status' => $status])->save();

        return $report;
    }

    /** Without a report, an admin sees the offer but not its chat: messages are private. */
    public function test_admin_cannot_read_a_chat_without_a_report(): void
    {
        $admin = User::factory()->admin()->create();
        $this->send($this->mikel);

        $this->getMessages($admin)->assertForbidden()
            ->assertJsonPath('message', 'Solo puedes ver los mensajes de una solicitud con una denuncia abierta.');
        $this->withToken($admin->createToken('test')->plainTextToken)->getJson("/api/offers/{$this->offer->id}")->assertOk();
    }

    /** While a report about this offer is open, an admin can read its chat to resolve it, but never write in it or mark it as read. */
    public function test_admin_can_read_the_chat_of_an_offer_with_an_open_report(): void
    {
        $admin = User::factory()->admin()->create();
        $this->send($this->mikel);
        $this->report();

        $this->getMessages($admin)->assertOk()->assertJsonCount(1, 'data');
        $this->send($admin)->assertForbidden();
        $this->markRead($admin)->assertForbidden();
    }

    /** Once the report is resolved, the chat is private again. */
    #[DataProvider('resolvedStatuses')]
    public function test_admin_cannot_read_it_once_the_report_is_resolved(string $status): void
    {
        $admin = User::factory()->admin()->create();
        $this->report($status);

        $this->getMessages($admin)->assertForbidden();
    }

    public static function resolvedStatuses(): array
    {
        return [['valid'], ['dismissed']];
    }

    /** A report opens only the chat of its own offer, not the others between the same people. */
    public function test_a_report_on_another_offer_does_not_open_this_chat(): void
    {
        $admin = User::factory()->admin()->create();
        $this->report('open', $this->makeOffer($this->mikel, Book::factory()->for($this->ane)->create()));

        $this->getMessages($admin)->assertForbidden();
    }

    /** A report about a user, with no offer, opens no chat at all. */
    public function test_a_report_without_an_offer_opens_no_chat(): void
    {
        $admin = User::factory()->admin()->create();
        $report = $this->report();
        $report->forceFill(['offer_id' => null])->save();

        $this->getMessages($admin)->assertForbidden();
    }

    /** The parties don't need a report, of course; and a report doesn't let anyone else in. */
    public function test_a_report_does_not_open_the_chat_to_other_users(): void
    {
        $this->report();

        $this->getMessages(User::factory()->create())->assertNotFound();
        $this->getMessages($this->mikel)->assertOk();
    }

    public function test_offer_that_does_not_exist_gets_404(): void
    {
        $this->postAction(999999, 'messages', $this->mikel, ['body' => 'Hola'])->assertNotFound();
    }

    // ------------------------------------------------------------------ reading

    /** Texts and cards together, newest first; cards have no sender. */
    public function test_lists_texts_and_cards_newest_first(): void
    {
        $this->offer->messages()->create(['type' => 'offer_created']);
        $this->send($this->mikel, 'Primero');
        $this->send($this->ane, 'Segundo');

        $response = $this->getMessages($this->ane)->assertOk();

        $this->assertSame([['text', 'Segundo'], ['text', 'Primero'], ['offer_created', null]],
            collect($response->json('data'))->map(fn ($m) => [$m['type'], $m['body']])->all());
        $response->assertJsonPath('data.0.sender.username', 'Ane');
        $response->assertJsonPath('data.2.sender', null);
        $response->assertJsonPath('data.0.offer_id', $this->offer->id);
    }

    /** 20 per page with a cursor: a message that arrives meanwhile doesn't push an old one onto the next page again. */
    public function test_cursor_pagination_is_not_shifted_by_new_messages(): void
    {
        foreach (range(1, 25) as $n) {
            $this->offer->messages()->make(['type' => 'text', 'body' => "Mensaje {$n}"])->sender()->associate($this->mikel)->save();
        }

        $first = $this->getMessages($this->ane)->assertOk();
        $first->assertJsonCount(20, 'data');
        $first->assertJsonPath('data.0.body', 'Mensaje 25');
        $cursor = $first->json('meta.next_cursor');
        $this->assertNotNull($cursor);

        $this->send($this->mikel, 'Nuevo');

        $second = $this->getMessages($this->ane, '?cursor='.$cursor)->assertOk();
        $this->assertSame(['Mensaje 5', 'Mensaje 4', 'Mensaje 3', 'Mensaje 2', 'Mensaje 1'], $second->json('data.*.body'));
        $second->assertJsonPath('meta.next_cursor', null);
    }

    /** Reading doesn't mark anything as read: that is POST messages/read. */
    public function test_reading_does_not_mark_as_read(): void
    {
        $this->send($this->mikel);

        $this->getMessages($this->ane)->assertOk();

        $this->assertSame(1, $this->unreadFor($this->ane));
    }

    // ------------------------------------------------------------------ writing

    /** Both parties can write while the offer is open, accepted (to agree on the handover) or completed. */
    #[DataProvider('writableStatuses')]
    public function test_both_parties_can_write(string $status): void
    {
        $this->offer->forceFill(['offer_status_id' => $this->statusId($status)])->save();

        $this->send($this->mikel, 'Del solicitante')->assertCreated()
            ->assertJsonPath('data.type', 'text')
            ->assertJsonPath('data.body', 'Del solicitante')
            ->assertJsonPath('data.sender.username', 'Mikel')
            ->assertJsonPath('data.payload', null);
        $this->send($this->ane, 'De la propietaria')->assertCreated();

        $this->assertDatabaseHas('messages', ['offer_id' => $this->offer->id, 'user_sender_id' => $this->mikel->id, 'type' => 'text', 'body' => 'Del solicitante']);
        $this->assertDatabaseHas('messages', ['offer_id' => $this->offer->id, 'user_sender_id' => $this->ane->id, 'body' => 'De la propietaria']);
    }

    public static function writableStatuses(): array
    {
        return [['pending'], ['counteroffer'], ['accepted'], ['completed']];
    }

    /** RN-14: rejected and cancelled (expired ones are cancelled too) are read-only. Reading still works. */
    #[DataProvider('readOnlyStatuses')]
    public function test_closed_offers_are_read_only(string $status): void
    {
        $this->offer->forceFill(['offer_status_id' => $this->statusId($status)])->save();

        $this->send($this->mikel)->assertConflict()->assertJsonPath('code', 'CHAT_READ_ONLY');
        $this->send($this->ane)->assertConflict()->assertJsonPath('code', 'CHAT_READ_ONLY');

        $this->assertDatabaseCount('messages', 0);
        $this->getMessages($this->mikel)->assertOk();
        $this->markRead($this->mikel)->assertNoContent();
    }

    /** GET /offers/{offer} says so too, so the front end can disable the text box before anyone tries. */
    #[DataProvider('writableStatuses')]
    #[DataProvider('readOnlyStatuses')]
    public function test_the_offer_says_whether_its_chat_is_read_only(string $status): void
    {
        $this->offer->forceFill(['offer_status_id' => $this->statusId($status)])->save();

        $this->withToken($this->mikel->createToken('test')->plainTextToken)
            ->getJson("/api/offers/{$this->offer->id}")
            ->assertOk()
            ->assertJsonPath('data.chat_read_only', in_array($status, ['rejected', 'cancelled'], true));
    }

    public static function readOnlyStatuses(): array
    {
        return [['rejected'], ['cancelled']];
    }

    /** RN-15: a block in either direction stops both from writing. */
    #[DataProvider('blockDirections')]
    public function test_a_block_either_way_stops_writing(string $blocker): void
    {
        [$who, $whom] = $blocker === 'owner' ? [$this->ane, $this->mikel] : [$this->mikel, $this->ane];
        $who->blockedUsers()->attach($whom->id);

        $this->send($this->mikel)->assertConflict()->assertJsonPath('code', 'USER_BLOCKED');
        $this->send($this->ane)->assertConflict()->assertJsonPath('code', 'USER_BLOCKED');
        $this->assertDatabaseCount('messages', 0);
    }

    public static function blockDirections(): array
    {
        return ['the owner blocked' => ['owner'], 'the requester blocked' => ['requester']];
    }

    #[DataProvider('invalidBodies')]
    public function test_invalid_body_gets_422(mixed $body): void
    {
        $this->send($this->mikel, $body)->assertUnprocessable()->assertJsonValidationErrors('body');
        $this->assertDatabaseCount('messages', 0);
    }

    public static function invalidBodies(): array
    {
        return [
            'empty' => [''],
            'only spaces' => ['   '],
            'too long' => [str_repeat('a', 1001)],
            'not text' => [['hola']],
            'missing' => [null],
        ];
    }

    /** 1000 characters is the limit, counted as characters (ñ, tildes and emoji are one each), not bytes. */
    public function test_a_message_of_1000_characters_is_accepted(): void
    {
        $this->send($this->mikel, str_repeat('ñ', 999).'😅')->assertCreated();
    }

    public function test_spaces_around_the_text_are_trimmed(): void
    {
        $this->send($this->mikel, '  Hola  ')->assertCreated()->assertJsonPath('data.body', 'Hola');
    }

    // ------------------------------------------------------------------ unread and notifications

    /**
     * My own messages are never unread for me. Writing doesn't mark the chat as read (the front end calls messages/read),
     * so a reply that arrives in the same second as my message still counts as unread.
     */
    public function test_my_own_messages_are_never_unread_for_me(): void
    {
        $this->freezeSecond();
        $this->send($this->ane, 'Pregunto');

        $this->send($this->mikel, 'Contesto en el mismo segundo');

        $this->assertSame(1, $this->unreadFor($this->ane));
        $this->assertSame(1, $this->unreadFor($this->mikel));
    }

    /** One message_received while unread, not one per message; once the chat is read, the next message notifies again. */
    public function test_one_notification_per_unread_chat(): void
    {
        $this->send($this->mikel, 'Uno');
        $this->send($this->mikel, 'Dos');

        $this->assertSame(1, $this->messageNotificationsOf($this->ane)->count());
        $this->assertSame(0, $this->messageNotificationsOf($this->mikel)->count());
        $this->assertSame([
            'type' => 'message_received',
            'text' => 'Mikel te ha escrito sobre «Cien años de soledad».',
            'link' => ['resource' => 'chat', 'id' => $this->offer->id],
        ], $this->messageNotificationsOf($this->ane)->first()->data);

        $this->markRead($this->ane);
        $this->send($this->mikel, 'Tres');

        $this->assertSame(2, $this->messageNotificationsOf($this->ane)->count());
        $this->assertSame(1, $this->ane->unreadNotifications()->count());
    }

    /** Another chat's unread notification doesn't stop this one's. */
    public function test_notifications_are_per_chat(): void
    {
        $other = $this->makeOffer($this->mikel, Book::factory()->for($this->ane)->create());
        $this->postAction($other, 'messages', $this->mikel, ['body' => 'En otra solicitud'])->assertCreated();

        $this->send($this->mikel);

        $this->assertSame(2, $this->messageNotificationsOf($this->ane)->count());
    }

    // ------------------------------------------------------------------ mark as read

    public function test_mark_as_read_sets_my_unread_to_zero_and_reads_the_notification(): void
    {
        $this->send($this->mikel, 'Uno');
        $this->send($this->mikel, 'Dos');
        $this->offer->messages()->create(['type' => 'accepted']);
        $this->assertSame(3, $this->unreadFor($this->ane));

        $this->markRead($this->ane)->assertNoContent();

        $this->assertSame(0, $this->unreadFor($this->ane));
        $this->assertSame(0, $this->ane->unreadNotifications()->count());
    }

    public function test_mark_as_read_does_not_move_the_offer_up(): void
    {
        $before = now()->subDay()->startOfSecond();
        $this->offer->forceFill(['updated_at' => $before])->save();

        $this->markRead($this->ane)->assertNoContent();

        $this->assertNotNull($this->offer->fresh()->owner_last_read_at);
        $this->assertEquals($before, $this->offer->fresh()->updated_at);
    }

    /** Only mine: the other party's last read and notifications don't change. */
    public function test_mark_as_read_only_changes_mine(): void
    {
        $this->send($this->ane, 'Para Mikel');
        $this->send($this->mikel, 'Para Ane');

        $this->markRead($this->ane)->assertNoContent();

        $this->assertSame(1, $this->unreadFor($this->mikel));
        $this->assertSame(1, $this->mikel->unreadNotifications()->count());
    }

    /** All or nothing: if the message can't be saved, nothing else changes either. */
    public function test_nothing_changes_if_the_message_fails(): void
    {
        $before = $this->offer->fresh()->only(['requester_last_read_at', 'owner_last_read_at']);
        Message::creating(fn () => throw new \RuntimeException('falla'));

        $this->withoutExceptionHandling();
        try {
            $this->send($this->mikel);
            $this->fail('Expected the message to fail.');
        } catch (\RuntimeException) {
        }

        $this->assertDatabaseCount('messages', 0);
        $this->assertSame(0, $this->ane->notifications()->count());
        $this->assertSame($before, $this->offer->fresh()->only(['requester_last_read_at', 'owner_last_read_at']));
    }
}
