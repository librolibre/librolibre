<?php

namespace Tests\Feature\Api\Offers;

use App\Models\Book;
use App\Models\Message;
use App\Models\User;
use Database\Seeders\OfferStatusSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * GET /offers?inbox=sent|received|history (#65, RF-26, CU-11): my requests, in three tabs; and inbox=chats, my active chats.
 *
 * - sent: I am the requester and it is still in progress (pending, counteroffer, accepted).
 * - received: the requested book is mine and it is still in progress.
 * - history: closed (completed, rejected, cancelled), from either side.
 * - chats: every offer whose chat can still be written in (not rejected or cancelled), newest message first.
 *
 * book_id (RF-23, used by #61) keeps only the requests for one of my books.
 * Each item is the whole Offer, and unread_messages is counted from my side of each offer.
 */
class ListOffersTest extends TestCase
{
    use CreatesOffers;
    use RefreshDatabase;

    private User $me;

    private User $ane;

    private User $iker;

    private Book $mineA;

    private Book $mineB;

    private Book $aneBook;

    private Book $ikerBook;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(OfferStatusSeeder::class);

        $this->me = User::factory()->create(['username' => 'Mikel']);
        $this->ane = User::factory()->create(['username' => 'Ane']);
        $this->iker = User::factory()->create(['username' => 'Iker']);

        $this->mineA = Book::factory()->for($this->me)->create(['title' => 'Cien años de soledad']);
        $this->mineB = Book::factory()->for($this->me)->donation()->create(['title' => 'Rayuela']);
        $this->aneBook = Book::factory()->for($this->ane)->create();
        $this->ikerBook = Book::factory()->for($this->iker)->create();
    }

    /** @param  array<string, mixed>  $query */
    private function list(array $query, ?User $user = null): TestResponse
    {
        // Authentication necessary after each request because if not the guard keeps the user of the previous request
        $this->app['auth']->forgetGuards();

        return $this->withToken(($user ?? $this->me)->createToken('test')->plainTextToken)
            ->getJson('/api/offers?'.http_build_query($query));
    }

    /**
     * The ids in the response, sorted, to compare with assertSame whatever the order.
     *
     * @return list<int>
     */
    private function ids(TestResponse $response): array
    {
        return collect($response->assertOk()->json('data'))->pluck('id')->sort()->values()->all();
    }

    /**
     * @param  list<int>  $ids
     * @return list<int>
     */
    private function sorted(array $ids): array
    {
        sort($ids);

        return $ids;
    }

    // ------------------------------------------------------------------
    // Access and validation
    // ------------------------------------------------------------------

    /** Without a token, 401. */
    public function test_requires_a_token(): void
    {
        $this->getJson('/api/offers?inbox=sent')->assertUnauthorized();
    }

    /** @return array<string, array{array<string, mixed>}> */
    public static function invalidInboxes(): array
    {
        return [
            'missing' => [[]],
            'empty' => [['inbox' => '']],
            'unknown tab' => [['inbox' => 'all']],
        ];
    }

    /** inbox is required and must be one of the three tabs. */
    #[DataProvider('invalidInboxes')]
    public function test_inbox_must_be_a_known_tab(array $query): void
    {
        $this->list($query)->assertUnprocessable()->assertJsonValidationErrors('inbox');
    }

    // ------------------------------------------------------------------
    // The three tabs
    // ------------------------------------------------------------------

    /** sent: the requests I made that are still in progress; not the closed ones, not the ones I received. */
    public function test_sent_shows_my_requests_in_progress(): void
    {
        $pending = $this->makeOffer($this->me, $this->aneBook);
        $counteroffer = $this->makeOffer($this->me, $this->ikerBook, 'counteroffer');
        $accepted = $this->makeOffer($this->me, Book::factory()->for($this->ane)->create(), 'accepted');
        // Not in sent: closed, and received
        $this->makeOffer($this->me, Book::factory()->for($this->ane)->create(), 'rejected');
        $this->makeOffer($this->iker, $this->mineA);

        $this->assertSame(
            $this->sorted([$pending->id, $counteroffer->id, $accepted->id]),
            $this->ids($this->list(['inbox' => 'sent'])),
        );
    }

    /** received: the requests for my books that are still in progress, trades and donations. */
    public function test_received_shows_requests_for_my_books_in_progress(): void
    {
        $trade = $this->makeOffer($this->ane, $this->mineA);
        $donation = $this->makeOffer($this->iker, $this->mineB, 'pending', 'donation');
        $counteroffer = $this->makeOffer($this->iker, $this->mineA, 'counteroffer');
        $accepted = $this->makeOffer($this->ane, $this->mineB, 'accepted');
        // Not in received: sent, and closed
        $this->makeOffer($this->me, $this->aneBook);
        $this->makeOffer($this->ane, $this->mineA, 'cancelled');

        $this->assertSame(
            $this->sorted([$trade->id, $donation->id, $counteroffer->id, $accepted->id]),
            $this->ids($this->list(['inbox' => 'received'])),
        );
    }

    /** history: the closed requests, the ones I made and the ones I received. */
    public function test_history_shows_closed_requests_from_both_sides(): void
    {
        $completed = $this->makeOffer($this->me, $this->aneBook, 'completed');
        $rejected = $this->makeOffer($this->iker, $this->mineA, 'rejected');
        $cancelled = $this->makeOffer($this->me, $this->ikerBook, 'cancelled', 'donation');
        // Not in history: still in progress
        $this->makeOffer($this->me, Book::factory()->for($this->ane)->create());
        $this->makeOffer($this->ane, $this->mineB, 'accepted');

        $this->assertSame(
            $this->sorted([$completed->id, $rejected->id, $cancelled->id]),
            $this->ids($this->list(['inbox' => 'history'])),
        );
    }

    /** @return array<string, array{string, string}> */
    public static function tabs(): array
    {
        return [
            'sent' => ['sent', 'pending'],
            'received' => ['received', 'pending'],
            'history' => ['history', 'rejected'],
        ];
    }

    /** Requests between other people never appear, in any tab. */
    #[DataProvider('tabs')]
    public function test_other_peoples_requests_never_appear(string $inbox, string $status): void
    {
        $this->makeOffer($this->ane, $this->ikerBook, $status);
        $this->makeOffer($this->iker, $this->aneBook, $status);

        $this->assertSame([], $this->ids($this->list(['inbox' => $inbox])));
    }

    // ------------------------------------------------------------------
    // What each item brings
    // ------------------------------------------------------------------

    /** Each item is the whole Offer of the contract, inside a paginated list. */
    public function test_each_request_is_the_whole_offer(): void
    {
        $offered = Book::factory()->for($this->ane)->create(['title' => 'Ensayo sobre la ceguera']);
        $offer = $this->makeOffer($this->ane, $this->mineA, 'pending', 'trade', $offered);

        $this->list(['inbox' => 'received'])
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $offer->id)
            ->assertJsonPath('data.0.type', 'trade')
            ->assertJsonPath('data.0.status', 'pending')
            ->assertJsonPath('data.0.requested_book.id', $this->mineA->id)
            ->assertJsonPath('data.0.requested_book.title', 'Cien años de soledad')
            ->assertJsonPath('data.0.offered_book.id', $offered->id)
            ->assertJsonPath('data.0.offered_book.title', 'Ensayo sobre la ceguera')
            ->assertJsonPath('data.0.requester.id', $this->ane->id)
            ->assertJsonPath('data.0.requester.username', 'Ane')
            ->assertJsonPath('data.0.owner.id', $this->me->id)
            ->assertJsonPath('data.0.owner.username', 'Mikel')
            ->assertJsonStructure([
                'data' => [[
                    'id', 'type', 'status', 'requested_book', 'offered_book',
                    'requester' => ['id', 'username', 'photo_url'],
                    'owner' => ['id', 'username', 'photo_url'],
                    'message', 'counteroffer_made', 'delivery_confirmed_by_me', 'delivery_confirmed_by_other',
                    'chat_read_only', 'unread_messages', 'last_message', 'can_rate', 'expires_at', 'created_at', 'updated_at',
                ]],
                'links' => ['first', 'last', 'prev', 'next'],
                'meta' => ['current_page', 'last_page', 'per_page', 'total'],
            ]);
    }

    /** A donation request has no offered book. */
    public function test_a_donation_has_no_offered_book(): void
    {
        $this->makeOffer($this->iker, $this->mineB, 'pending', 'donation');

        $this->list(['inbox' => 'received'])
            ->assertOk()
            ->assertJsonPath('data.0.type', 'donation')
            ->assertJsonPath('data.0.offered_book', null);
    }

    /**
     * unread_messages is counted from my side of each offer: messages I didn't send (system cards count),
     * after my last_read_at (all of them if I never opened the chat).
     */
    public function test_unread_messages_are_counted_from_my_side(): void
    {
        $read = Carbon::parse('2026-12-01 10:00:00');

        // Sent: I am the requester and I read the chat at $read
        $sent = $this->makeOffer($this->me, $this->aneBook, attributes: ['requester_last_read_at' => $read]);
        Message::factory()->card('offer_created')->create(['offer_id' => $sent->id, 'created_at' => $read]);
        Message::factory()->create(['offer_id' => $sent->id, 'user_sender_id' => $this->ane->id, 'created_at' => $read->copy()->addHour()]);
        Message::factory()->create(['offer_id' => $sent->id, 'user_sender_id' => $this->me->id, 'created_at' => $read->copy()->addHours(2)]);

        // Received: I am the owner and I never opened the chat
        $received = $this->makeOffer($this->iker, $this->mineA);
        Message::factory()->card('offer_created')->create(['offer_id' => $received->id, 'created_at' => $read]);
        Message::factory()->create(['offer_id' => $received->id, 'user_sender_id' => $this->iker->id, 'created_at' => $read->copy()->addHour()]);
        Message::factory()->create(['offer_id' => $received->id, 'user_sender_id' => $this->me->id, 'created_at' => $read->copy()->addHours(2)]);

        // Read before $read: no; Ane's message after $read: yes; mine: no
        $this->list(['inbox' => 'sent'])->assertJsonPath('data.0.id', $sent->id)->assertJsonPath('data.0.unread_messages', 1);
        // Never read: the card and Iker's message; mine: no
        $this->list(['inbox' => 'received'])->assertJsonPath('data.0.id', $received->id)->assertJsonPath('data.0.unread_messages', 2);
        // The same offer seen by Ane, the owner who never opened it: the card and my message; hers: no
        $this->list(['inbox' => 'received'], $this->ane)->assertJsonPath('data.0.id', $sent->id)->assertJsonPath('data.0.unread_messages', 2);
    }

    // ------------------------------------------------------------------
    // Last message and active chats
    // ------------------------------------------------------------------

    public function test_last_message_is_the_newest_one_seen_from_my_side(): void
    {
        $offer = $this->makeOffer($this->ane, $this->mineA);
        Message::factory()->card('offer_created')->create(['offer_id' => $offer->id]);
        Message::factory()->create(['offer_id' => $offer->id, 'user_sender_id' => $this->me->id, 'body' => 'Primero']);
        $last = Message::factory()->create(['offer_id' => $offer->id, 'user_sender_id' => $this->ane->id, 'body' => '¿Quedamos el sábado?']);

        $expected = [
            'type' => 'text',
            'body' => '¿Quedamos el sábado?',
            'payload' => null,
            'sent_by_me' => false,
            'created_at' => $last->fresh()->created_at->toJSON(),
        ];

        $this->list(['inbox' => 'received'])->assertJsonPath('data.0.last_message', $expected);
        $this->list(['inbox' => 'sent'], $this->ane)->assertJsonPath('data.0.last_message', [...$expected, 'sent_by_me' => true]);
    }

    public function test_last_message_can_be_a_card(): void
    {
        $offer = $this->makeOffer($this->ane, $this->mineA, 'rejected');
        Message::factory()->create(['offer_id' => $offer->id]);
        Message::factory()->card('rejected', ['reason' => 'book_reserved'])->create(['offer_id' => $offer->id]);

        $this->list(['inbox' => 'history'])
            ->assertJsonPath('data.0.last_message.type', 'rejected')
            ->assertJsonPath('data.0.last_message.body', null)
            ->assertJsonPath('data.0.last_message.payload', ['reason' => 'book_reserved'])
            ->assertJsonPath('data.0.last_message.sent_by_me', false);
    }

    public function test_last_message_is_null_without_messages(): void
    {
        $this->makeOffer($this->ane, $this->mineA);

        $this->list(['inbox' => 'received'])->assertJsonCount(1, 'data')->assertJsonPath('data.0.last_message', null);
    }

    public function test_chats_shows_the_active_ones_from_both_sides(): void
    {
        $active = [
            $this->makeOffer($this->me, $this->aneBook, 'pending')->id,
            $this->makeOffer($this->ane, $this->mineA, 'counteroffer')->id,
            $this->makeOffer($this->me, $this->ikerBook, 'accepted')->id,
            $this->makeOffer($this->iker, $this->mineA, 'completed')->id,
        ];
        $this->makeOffer($this->me, $this->aneBook, 'rejected');
        $this->makeOffer($this->iker, $this->mineB, 'cancelled');
        $this->makeOffer($this->ane, $this->ikerBook, 'accepted');

        $response = $this->list(['inbox' => 'chats']);

        $this->assertSame($this->sorted($active), $this->ids($response));
        $this->assertSame([false], array_values(array_unique($response->json('data.*.chat_read_only'))));
    }

    public function test_chats_has_the_newest_message_first(): void
    {
        $quiet = $this->makeOffer($this->me, $this->aneBook, attributes: ['updated_at' => now()]);
        $first = $this->makeOffer($this->ane, $this->mineA, attributes: ['updated_at' => now()->subDays(3)]);
        $second = $this->makeOffer($this->me, $this->ikerBook, attributes: ['updated_at' => now()->subDay()]);
        Message::factory()->create(['offer_id' => $first->id]);
        Message::factory()->create(['offer_id' => $second->id]);

        $this->assertSame([$second->id, $first->id, $quiet->id], $this->list(['inbox' => 'chats'])->json('data.*.id'));

        Message::factory()->create(['offer_id' => $first->id]);

        $this->assertSame([$first->id, $second->id, $quiet->id], $this->list(['inbox' => 'chats'])->json('data.*.id'));
    }

    // ------------------------------------------------------------------
    // Order and pagination
    // ------------------------------------------------------------------

    /** The most recent activity first (updated_at). */
    public function test_most_recent_activity_first(): void
    {
        $older = $this->makeOffer($this->me, $this->aneBook, attributes: ['updated_at' => now()->subDays(2)]);
        $newer = $this->makeOffer($this->me, $this->ikerBook, attributes: ['updated_at' => now()->subDay()]);

        $this->list(['inbox' => 'sent'])
            ->assertJsonPath('data.0.id', $newer->id)
            ->assertJsonPath('data.1.id', $older->id);
    }

    /** 20 per page, and the page links keep the tab. */
    public function test_twenty_per_page(): void
    {
        for ($i = 0; $i < 21; $i++) {
            $this->makeOffer($this->me, Book::factory()->for($this->ane)->create());
        }

        $first = $this->list(['inbox' => 'sent'])
            ->assertOk()
            ->assertJsonCount(20, 'data')
            ->assertJsonPath('meta.per_page', 20)
            ->assertJsonPath('meta.total', 21)
            ->assertJsonPath('meta.last_page', 2);
        $this->assertStringContainsString('inbox=sent', $first->json('links.next'));

        $this->list(['inbox' => 'sent', 'page' => 2])->assertOk()->assertJsonCount(1, 'data');
    }

    // ------------------------------------------------------------------
    // book_id (RF-23)
    // ------------------------------------------------------------------

    /** book_id keeps only the requests for that book of mine (to choose who gets a donation, #61). */
    public function test_book_id_keeps_the_requests_for_one_of_my_books(): void
    {
        $fromAne = $this->makeOffer($this->ane, $this->mineB, 'pending', 'donation');
        $fromIker = $this->makeOffer($this->iker, $this->mineB, 'pending', 'donation');
        $this->makeOffer($this->iker, $this->mineA);

        $this->assertSame(
            $this->sorted([$fromAne->id, $fromIker->id]),
            $this->ids($this->list(['inbox' => 'received', 'book_id' => $this->mineB->id])),
        );
    }

    /** @return array<string, array{string}> */
    public static function invalidBookIds(): array
    {
        return [
            'someone else\'s book' => ['other'],
            'missing book' => ['missing'],
            'not a number' => ['text'],
        ];
    }

    /** book_id must be one of my books: someone else's or a missing one is a 422, not an empty list. */
    #[DataProvider('invalidBookIds')]
    public function test_book_id_must_be_one_of_my_books(string $case): void
    {
        $bookId = match ($case) {
            'other' => $this->aneBook->id,
            'missing' => 999999,
            'text' => 'abc',
        };

        $this->list(['inbox' => 'received', 'book_id' => $bookId])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('book_id');
    }

    // ------------------------------------------------------------------
    // People I can no longer see
    // ------------------------------------------------------------------

    /** As in GET /offers/{offer}: someone who blocked me is «Usuario desconocido», and their book is gone. */
    public function test_someone_who_blocked_me_is_unknown_in_the_list(): void
    {
        $offer = $this->makeOffer($this->me, $this->aneBook, 'cancelled');
        $this->ane->blockedUsers()->attach($this->me->id);

        $this->list(['inbox' => 'history'])
            ->assertOk()
            ->assertJsonPath('data.0.id', $offer->id)
            ->assertJsonPath('data.0.owner.username', 'Usuario desconocido')
            ->assertJsonPath('data.0.requested_book.id', null);
    }

    // ------------------------------------------------------------------
    // Performance
    // ------------------------------------------------------------------

    /** @return array<string, array{string}> */
    public static function listsWithReceivedOffers(): array
    {
        return ['received' => ['received'], 'chats' => ['chats']];
    }

    /**
     * The number of queries does not grow with the number of offers (no N+1, unread_messages and last_message included).
     * Also checks the block checks are preloaded (User::withBlockedMe): BookPolicy and UserPolicy
     * would otherwise ask the database once per person and book.
     */
    #[DataProvider('listsWithReceivedOffers')]
    public function test_query_count_does_not_grow_with_results(string $inbox): void
    {
        // A trade and a donation from the start, so both books' relations are loaded in both runs
        $trade = $this->makeOffer($this->ane, $this->mineA);
        $this->makeOffer($this->iker, $this->mineB, 'pending', 'donation');
        Message::factory()->card('offer_created')->create(['offer_id' => $trade->id]);

        DB::enableQueryLog();
        $this->actingAs($this->me)->getJson('/api/offers?inbox='.$inbox)->assertOk()->assertJsonCount(2, 'data');
        $withTwo = count(DB::getQueryLog());

        $this->makeOffer($this->iker, $this->mineA, 'counteroffer');
        $this->makeOffer($this->ane, $this->mineB, 'pending', 'donation');
        $other = $this->makeOffer(User::factory()->create(), $this->mineA);
        Message::factory()->card('offer_created')->create(['offer_id' => $other->id]);
        $this->makeOffer(User::factory()->create(), $this->mineB, 'accepted');

        DB::flushQueryLog();
        $this->actingAs($this->me)->getJson('/api/offers?inbox='.$inbox)->assertOk()->assertJsonCount(6, 'data');
        $withSix = count(DB::getQueryLog());

        $this->assertSame($withTwo, $withSix);
    }
}
