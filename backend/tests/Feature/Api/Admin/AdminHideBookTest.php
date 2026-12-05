<?php

namespace Tests\Feature\Api\Admin;

use App\Models\Book;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * POST /admin/books/{book}/hide and /restore (#53, RF-35, RN-18, CU-19).
 *
 *     available, locked, paused ──hide (reason)──▶ hidden ──restore──▶ available
 *     reserved ──hide (reason + confirm_cancellation)──▶ hidden
 *
 * Each action leaves a row in admin_actions and a notification for the owner (Laravel's notifications table).
 * A change that isn't allowed is 409 (BusinessRuleError): BOOK_RESERVED without confirmation, INVALID_STATUS otherwise.
 *
 * Still to add in Sprint 4 (when offers can be made and accepted, #55 onwards):
 * - hiding cancels the book's ongoing offers and notifies the other side (RN-18)
 * - hiding a reserved book with confirm_cancellation cancels the accepted exchange
 */
class AdminHideBookTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->admin()->create();
        $this->owner = User::factory()->create();
    }

    private function book(string $status = 'available'): Book
    {
        return Book::factory()->for($this->owner)->status($status)->create(['title' => 'Cien años de soledad']);
    }

    /** @param  array<string, mixed>  $body */
    private function hide(Book $book, array $body = ['reason' => 'Contenido inapropiado.'], ?User $user = null): TestResponse
    {
        return $this->withToken(($user ?? $this->admin)->createToken('test')->plainTextToken)
            ->postJson("/api/admin/books/{$book->id}/hide", $body);
    }

    private function restore(Book $book, ?User $user = null): TestResponse
    {
        return $this->withToken(($user ?? $this->admin)->createToken('test')->plainTextToken)
            ->postJson("/api/admin/books/{$book->id}/restore");
    }

    private function assertStatus(Book $book, string $status): void
    {
        $this->assertDatabaseHas('books', ['id' => $book->id, 'status' => $status]);
    }

    /** Nothing was recorded: no admin action and no notification. */
    private function assertNothingRecorded(): void
    {
        $this->assertDatabaseCount('admin_actions', 0);
        $this->assertDatabaseCount('notifications', 0);
    }

    /** As a visitor: the test client keeps the last token and user between requests. */
    private function asVisitor(): static
    {
        $this->app['auth']->forgetGuards();

        return $this->withoutToken();
    }

    // ------------------------------------------------------------------
    // Access (both actions)
    // ------------------------------------------------------------------

    /** @return array<string, array{string}> */
    public static function actions(): array
    {
        return [
            'hide' => ['hide'],
            'restore' => ['restore'],
        ];
    }

    /** Without a token, 401. */
    #[DataProvider('actions')]
    public function test_actions_require_a_token(string $action): void
    {
        $book = $this->book($action === 'restore' ? 'hidden' : 'available');

        $this->postJson("/api/admin/books/{$book->id}/{$action}", ['reason' => 'Motivo.'])->assertUnauthorized();
    }

    /** A user who isn't an admin (the owner included): 403, and nothing changes. */
    #[DataProvider('actions')]
    public function test_actions_require_an_admin(string $action): void
    {
        $status = $action === 'restore' ? 'hidden' : 'available';
        $book = $this->book($status);

        $response = $action === 'hide' ? $this->hide($book, user: $this->owner) : $this->restore($book, $this->owner);

        $response->assertForbidden();
        $this->assertStatus($book, $status);
        $this->assertNothingRecorded();
    }

    /** A book that doesn't exist: 404. */
    #[DataProvider('actions')]
    public function test_missing_book_is_404(string $action): void
    {
        $this->withToken($this->admin->createToken('admin')->plainTextToken)
            ->postJson("/api/admin/books/999999/{$action}", ['reason' => 'Motivo.'])
            ->assertNotFound();
    }

    // ------------------------------------------------------------------
    // Hide
    // ------------------------------------------------------------------

    /** @return array<string, array{array<string, mixed>}> */
    public static function invalidReasons(): array
    {
        return [
            'missing' => [[]],
            'blank' => [['reason' => '   ']],
            'too long' => [['reason' => str_repeat('a', 501)]],
        ];
    }

    /** Hiding needs a reason (up to 500 characters): 422 and nothing changes. */
    #[DataProvider('invalidReasons')]
    public function test_hiding_needs_a_reason(array $body): void
    {
        $book = $this->book();

        $this->hide($book, $body)
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['reason']);

        $this->assertStatus($book, 'available');
        $this->assertNothingRecorded();
    }

    /** Hiding: 200 with the book, now hidden, and the action recorded with its admin and reason. */
    public function test_hide_a_book(): void
    {
        $book = $this->book();

        $this->hide($book, ['reason' => 'Contenido inapropiado.'])
            ->assertOk()
            ->assertJsonPath('data.id', $book->id)
            ->assertJsonPath('data.status', 'hidden');

        $this->assertStatus($book, 'hidden');
        $this->assertDatabaseHas('admin_actions', [
            'admin_id' => $this->admin->id,
            'action' => 'hide_book',
            'target_type' => 'book',
            'target_id' => $book->id,
            'reason' => 'Contenido inapropiado.',
        ]);
    }

    /** The owner gets a book_hidden notification with the reason, which leads to the book (RN-18). */
    public function test_hiding_notifies_the_owner_with_the_reason(): void
    {
        $book = $this->book();

        $this->hide($book, ['reason' => 'Contenido inapropiado.'])->assertOk();

        $notifications = $this->owner->notifications()->get();
        $this->assertCount(1, $notifications);
        $data = $notifications->first()->data;
        $this->assertSame('book_hidden', $data['type']);
        $this->assertStringContainsString('Cien años de soledad', $data['text']);
        $this->assertStringContainsString('Contenido inapropiado.', $data['text']);
        $this->assertSame(['resource' => 'book', 'id' => $book->id], $data['link']);
        // Only the owner is notified, never the admin
        $this->assertCount(0, $this->admin->notifications()->get());
    }

    /** A hidden book leaves the catalogue and the public detail page; its owner still sees it. */
    public function test_a_hidden_book_is_only_visible_to_its_owner(): void
    {
        $book = $this->book();

        $this->hide($book)->assertOk();

        $this->assertNotContains($book->id, $this->asVisitor()->getJson('/api/catalog')->json('data.*.id'));
        $this->asVisitor()->getJson("/api/books/{$book->id}")->assertNotFound();
        $this->app['auth']->forgetGuards();
        $this->withToken($this->owner->createToken('owner')->plainTextToken)
            ->getJson("/api/books/{$book->id}")
            ->assertOk()
            ->assertJsonPath('data.status', 'hidden');
    }

    /** @return array<string, array{string}> */
    public static function hideableStatuses(): array
    {
        return [
            'available' => ['available'],
            // Offered in another trade: it can be hidden (Sprint 4 cancels those offers)
            'locked' => ['locked'],
            // Paused by the owner: still reachable by a direct link, so it can be hidden too
            'paused' => ['paused'],
        ];
    }

    /** These statuses can be hidden directly. */
    #[DataProvider('hideableStatuses')]
    public function test_these_statuses_can_be_hidden(string $status): void
    {
        $book = $this->book($status);

        $this->hide($book)->assertOk()->assertJsonPath('data.status', 'hidden');
        $this->assertStatus($book, 'hidden');
    }

    /** A reserved book (promised in an accepted exchange): without confirm_cancellation, 409 BOOK_RESERVED (CU-19, 4b). */
    public function test_a_reserved_book_needs_confirmation(): void
    {
        $book = $this->book('reserved');

        foreach ([['reason' => 'Motivo.'], ['reason' => 'Motivo.', 'confirm_cancellation' => false]] as $body) {
            $this->hide($book, $body)
                ->assertConflict()
                ->assertJsonPath('code', 'BOOK_RESERVED');
        }

        $this->assertStatus($book, 'reserved');
        $this->assertNothingRecorded();
    }

    /** With confirm_cancellation: true, the reserved book is hidden. */
    public function test_a_reserved_book_is_hidden_with_confirmation(): void
    {
        $book = $this->book('reserved');

        $this->hide($book, ['reason' => 'Motivo.', 'confirm_cancellation' => true])
            ->assertOk()
            ->assertJsonPath('data.status', 'hidden');

        $this->assertStatus($book, 'hidden');
        $this->assertDatabaseCount('admin_actions', 1);
    }

    /** confirm_cancellation must be a boolean. */
    public function test_confirm_cancellation_must_be_a_boolean(): void
    {
        $this->hide($this->book('reserved'), ['reason' => 'Motivo.', 'confirm_cancellation' => 'maybe'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['confirm_cancellation']);
    }

    /** @return array<string, array{string}> */
    public static function notHideable(): array
    {
        return [
            'hidden' => ['hidden'],
            // Gone from the library (withdrawn) or handed over in an exchange (delivered): nothing to hide
            'withdrawn' => ['withdrawn'],
            'delivered' => ['delivered'],
        ];
    }

    /** Hiding a book that is already hidden, withdrawn or delivered: 409 INVALID_STATUS, nothing recorded. */
    #[DataProvider('notHideable')]
    public function test_these_statuses_cannot_be_hidden(string $status): void
    {
        $book = $this->book($status);

        $this->hide($book)
            ->assertConflict()
            ->assertJsonPath('code', 'INVALID_STATUS');

        $this->assertStatus($book, $status);
        $this->assertNothingRecorded();
    }

    // ------------------------------------------------------------------
    // Restore
    // ------------------------------------------------------------------

    /** Restoring a hidden book: 200, available again, back in the catalogue, the action recorded (no reason). */
    public function test_restore_a_hidden_book(): void
    {
        $book = $this->book('hidden');

        $this->restore($book)
            ->assertOk()
            ->assertJsonPath('data.id', $book->id)
            ->assertJsonPath('data.status', 'available');

        $this->assertStatus($book, 'available');
        $this->assertDatabaseHas('admin_actions', [
            'admin_id' => $this->admin->id,
            'action' => 'restore_book',
            'target_type' => 'book',
            'target_id' => $book->id,
            'reason' => null,
        ]);
        $this->assertContains($book->id, $this->asVisitor()->getJson('/api/catalog')->json('data.*.id'));
    }

    /** The owner gets a book_restored notification that leads to the book. */
    public function test_restoring_notifies_the_owner(): void
    {
        $book = $this->book('hidden');

        $this->restore($book)->assertOk();

        $notifications = $this->owner->notifications()->get();
        $this->assertCount(1, $notifications);
        $data = $notifications->first()->data;
        $this->assertSame('book_restored', $data['type']);
        $this->assertStringContainsString('Cien años de soledad', $data['text']);
        $this->assertSame(['resource' => 'book', 'id' => $book->id], $data['link']);
    }

    /** @return array<string, array{string}> */
    public static function notHidden(): array
    {
        return [
            'available' => ['available'],
            'locked' => ['locked'],
            'reserved' => ['reserved'],
            'delivered' => ['delivered'],
            // Paused by its owner: only the owner resumes it
            'paused' => ['paused'],
            'withdrawn' => ['withdrawn'],
        ];
    }

    /** Only a hidden book can be restored: from any other status, 409 INVALID_STATUS, nothing recorded. */
    #[DataProvider('notHidden')]
    public function test_only_a_hidden_book_can_be_restored(string $status): void
    {
        $book = $this->book($status);

        $this->restore($book)
            ->assertConflict()
            ->assertJsonPath('code', 'INVALID_STATUS');

        $this->assertStatus($book, $status);
        $this->assertNothingRecorded();
    }
}
