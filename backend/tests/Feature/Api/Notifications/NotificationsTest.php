<?php

namespace Tests\Feature\Api\Notifications;

use App\Models\Book;
use App\Models\User;
use App\Notifications\BookHidden;
use App\Notifications\BookRestored;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * The notification centre (#67, RF-27, CU-15): GET /notifications, /notifications/unread-count,
 * POST /notifications/{notification}/read and /notifications/read-all. Each user only reaches their own.
 */
class NotificationsTest extends TestCase
{
    use RefreshDatabase;

    private User $ane;

    private User $mikel;

    protected function setUp(): void
    {
        parent::setUp();

        $this->ane = User::factory()->create(['username' => 'Ane']);
        $this->mikel = User::factory()->create(['username' => 'Mikel']);
    }

    private function as(User $user): static
    {
        $this->app['auth']->forgetGuards();

        return $this->withToken($user->createToken('test')->plainTextToken);
    }

    /** A notification of $user, as the app saves them. */
    private function notification(User $user, array $attributes = [], string $text = 'Mikel quiere tu libro.'): DatabaseNotification
    {
        $notification = $user->notifications()->make([
            'id' => (string) Str::uuid(),
            'type' => 'test',
            'data' => ['type' => 'offer_received', 'text' => $text, 'link' => ['resource' => 'offer', 'id' => 15]],
        ]);
        $notification->forceFill($attributes)->save();

        return $notification;
    }

    private function unreadCount(User $user): int
    {
        return $this->as($user)->getJson('/api/notifications/unread-count')->assertOk()->json('count');
    }

    #[DataProvider('endpoints')]
    public function test_visitor_gets_401(string $method, string $url): void
    {
        $this->json($method, $url)->assertUnauthorized();
    }

    public static function endpoints(): array
    {
        return [
            ['GET', '/api/notifications'],
            ['GET', '/api/notifications/unread-count'],
            ['POST', '/api/notifications/read-all'],
            ['POST', '/api/notifications/9b2f3c1e-6a4d-4f0b-8c1a-2d5e7f9a1b3c/read'],
        ];
    }

    // ------------------------------------------------------------------ the list

    public function test_lists_my_notifications_newest_first(): void
    {
        $old = $this->notification($this->ane, ['created_at' => now()->subDay(), 'read_at' => now()], 'Antigua');
        $new = $this->notification($this->ane, [], 'Nueva');
        $this->notification($this->mikel);

        $response = $this->as($this->ane)->getJson('/api/notifications')->assertOk();

        $this->assertSame([$new->id, $old->id], $response->json('data.*.id'));
        $response->assertExactJsonStructure([
            'data' => ['*' => ['id', 'type', 'text', 'link' => ['resource', 'id'], 'read_at', 'created_at']],
            'links',
            'meta',
        ]);
        $response->assertJsonPath('data.0.type', 'offer_received');
        $response->assertJsonPath('data.0.text', 'Nueva');
        $response->assertJsonPath('data.0.link', ['resource' => 'offer', 'id' => 15]);
        $response->assertJsonPath('data.0.read_at', null);
        $this->assertNotNull($response->json('data.1.read_at'));
    }

    public function test_unread_only(): void
    {
        $this->notification($this->ane, ['read_at' => now()], 'Leída');
        $this->notification($this->ane, [], 'Sin leer');

        $this->assertSame(['Sin leer'], $this->as($this->ane)->getJson('/api/notifications?unread_only=1')->json('data.*.text'));
        $this->assertCount(2, $this->as($this->ane)->getJson('/api/notifications?unread_only=0')->json('data'));
    }

    /** All in the same second: the pages still don't repeat or skip any. */
    public function test_paginated_by_20_without_repeating(): void
    {
        $this->freezeSecond();
        foreach (range(1, 25) as $n) {
            $this->notification($this->ane);
        }

        $first = $this->as($this->ane)->getJson('/api/notifications')->assertJsonCount(20, 'data')->assertJsonPath('meta.total', 25);
        $second = $this->getJson('/api/notifications?page=2')->assertJsonCount(5, 'data');

        $this->assertCount(25, array_unique([...$first->json('data.*.id'), ...$second->json('data.*.id')]));
    }

    public function test_no_notifications_is_an_empty_list(): void
    {
        $this->as($this->ane)->getJson('/api/notifications')->assertOk()->assertJsonPath('data', []);
        $this->assertSame(0, $this->unreadCount($this->ane));
    }

    #[DataProvider('invalidQueries')]
    public function test_invalid_query_gets_422(string $query, string $field): void
    {
        $this->as($this->ane)->getJson('/api/notifications?'.$query)->assertUnprocessable()->assertJsonValidationErrors($field);
    }

    public static function invalidQueries(): array
    {
        return [['page=0', 'page'], ['unread_only=quizas', 'unread_only']];
    }

    /** The real classes, not only the test's: every one has the type, text and link the resource needs. */
    public function test_real_notifications_have_the_right_shape(): void
    {
        $book = Book::factory()->for($this->ane)->create(['title' => 'Patria']);
        $this->ane->notify(new BookHidden($book, 'Portada ofensiva'));
        $this->travel(1)->minutes();
        $this->ane->notify(new BookRestored($book));

        $response = $this->as($this->ane)->getJson('/api/notifications')->assertOk();

        $this->assertSame(['book_restored', 'book_hidden'], $response->json('data.*.type'));
        $response->assertJsonPath('data.0.link', ['resource' => 'book', 'id' => $book->id]);
        $this->assertStringContainsString('Patria', $response->json('data.0.text'));
    }

    // ------------------------------------------------------------------ marking as read

    public function test_marking_one_lowers_the_count_by_one(): void
    {
        $one = $this->notification($this->ane);
        $this->notification($this->ane);
        $this->assertSame(2, $this->unreadCount($this->ane));

        $this->as($this->ane)->postJson("/api/notifications/{$one->id}/read")->assertNoContent();

        $this->assertSame(1, $this->unreadCount($this->ane));
        $this->assertNotNull($one->fresh()->read_at);
    }

    public function test_marking_one_again_keeps_when_it_was_read(): void
    {
        $this->freezeSecond();
        $one = $this->notification($this->ane, ['read_at' => now()->subHour()]);

        $this->as($this->ane)->postJson("/api/notifications/{$one->id}/read")->assertNoContent();

        $this->assertTrue(now()->subHour()->equalTo($one->fresh()->read_at));
    }

    public function test_someone_elses_notification_gets_404(): void
    {
        $one = $this->notification($this->ane);

        $this->assertNotFoundMessage($this->as($this->mikel)->postJson("/api/notifications/{$one->id}/read"));

        $this->assertNull($one->fresh()->read_at);
    }

    /** The second one fits the route's pattern but is no UUID: PostgreSQL alone would answer 500. */
    #[DataProvider('unknownIds')]
    public function test_one_that_does_not_exist_gets_404(string $id): void
    {
        $this->assertNotFoundMessage($this->as($this->ane)->postJson("/api/notifications/{$id}/read"));
    }

    public static function unknownIds(): array
    {
        return [['9b2f3c1e-6a4d-4f0b-8c1a-2d5e7f9a1b3c'], [str_repeat('-', 36)]];
    }

    private function assertNotFoundMessage(TestResponse $response): void
    {
        $response->assertNotFound()->assertJsonPath('message', 'El recurso no existe o no es visible para el usuario.');
    }

    public function test_read_all_leaves_my_count_at_zero_and_nobody_elses(): void
    {
        $this->notification($this->ane);
        $this->notification($this->ane);
        $this->notification($this->mikel);

        $this->as($this->ane)->postJson('/api/notifications/read-all')->assertNoContent();

        $this->assertSame(0, $this->unreadCount($this->ane));
        $this->assertSame(1, $this->unreadCount($this->mikel));
    }
}
