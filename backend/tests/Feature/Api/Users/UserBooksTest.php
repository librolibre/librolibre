<?php

namespace Tests\Feature\Api\Users;

use App\Models\Book;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * GET /users/{user}/books (#49, RF-18): another user's library, from their profile.
 * The same books the catalogue shows, and the same 404 as their profile.
 */
class UserBooksTest extends TestCase
{
    use RefreshDatabase;

    private User $ane;

    private User $viewer;

    protected function setUp(): void
    {
        parent::setUp();

        $this->ane = User::factory()->create(['username' => 'Ane', 'latitude' => 42.85, 'longitude' => -2.67]);
        $this->viewer = User::factory()->create(['username' => 'Viewer', 'latitude' => 43.26, 'longitude' => -2.93]);
    }

    private function getBooks(User $owner, ?User $as = null)
    {
        $request = $as === null ? $this : $this->withToken($as->createToken('test')->plainTextToken);

        return $request->getJson('/api/users/'.$owner->id.'/books');
    }

    public function test_visitor_can_see_a_users_books(): void
    {
        $book = Book::factory()->for($this->ane)->create(['title' => 'Patria']);

        $response = $this->getBooks($this->ane);

        $response->assertOk();
        $response->assertJsonPath('data.0.id', $book->id);
        $response->assertJsonPath('data.0.title', 'Patria');
        $response->assertJsonPath('data.0.owner.username', 'Ane');
        // Visitors get no distance (RF-02), as in the catalogue
        $response->assertJsonMissingPath('data.0.distance_km');
    }

    /** Only what the catalogue shows: paused, hidden, withdrawn and delivered books are the owner's business. */
    public function test_only_available_locked_and_reserved_books_are_listed(): void
    {
        foreach (['available', 'locked', 'reserved', 'paused', 'hidden', 'withdrawn', 'delivered'] as $status) {
            Book::factory()->for($this->ane)->status($status)->create(['title' => $status]);
        }

        $titles = $this->getBooks($this->ane, $this->viewer)->assertOk()->json('data.*.title');

        $this->assertEqualsCanonicalizing(['available', 'locked', 'reserved'], $titles);
    }

    public function test_only_that_users_books_are_listed(): void
    {
        Book::factory()->for($this->ane)->create(['title' => 'De Ane']);
        Book::factory()->for($this->viewer)->create(['title' => 'Del otro']);

        $this->assertSame(['De Ane'], $this->getBooks($this->ane)->json('data.*.title'));
    }

    public function test_newest_first_and_paginated_by_20(): void
    {
        $this->freezeSecond();
        foreach (range(1, 21) as $day) {
            Book::factory()->for($this->ane)->create(['title' => "Libro {$day}", 'created_at' => now()->subDays(30 - $day)]);
        }

        $response = $this->getBooks($this->ane);

        $response->assertJsonCount(20, 'data');
        $response->assertJsonPath('data.0.title', 'Libro 21');
        $response->assertJsonPath('meta.total', 21);
        $this->assertSame(['Libro 1'], $this->getJson('/api/users/'.$this->ane->id.'/books?page=2')->json('data.*.title'));
    }

    /** Logged in: the distance to the owner, the same for every book, and is_mine false. */
    public function test_logged_in_user_gets_the_distance_to_the_owner(): void
    {
        Book::factory()->count(2)->for($this->ane)->create();

        $response = $this->getBooks($this->ane, $this->viewer)->assertOk();

        $expected = round($this->viewer->distanceTo($this->ane), 1);
        $this->assertEquals([$expected, $expected], $response->json('data.*.distance_km'));
        $response->assertJsonPath('data.0.is_mine', false);
    }

    public function test_distance_is_null_when_either_has_no_location(): void
    {
        Book::factory()->for($this->ane)->create();
        $this->viewer->forceFill(['latitude' => null, 'longitude' => null])->save();

        $this->getBooks($this->ane, $this->viewer)->assertOk()->assertJsonPath('data.0.distance_km', null);
    }

    /** My own library through this route: the same visible books, marked as mine. */
    public function test_my_own_books_come_marked_as_mine(): void
    {
        Book::factory()->for($this->viewer)->create();

        $this->getBooks($this->viewer, $this->viewer)->assertOk()->assertJsonPath('data.0.is_mine', true);
    }

    public function test_a_user_who_blocked_me_gets_404(): void
    {
        Book::factory()->for($this->ane)->create();
        $this->ane->blockedUsers()->attach($this->viewer->id);

        $this->getBooks($this->ane, $this->viewer)->assertNotFound();
    }

    /** If I blocked them I can still see their profile, and their books, with blocked_by_me so the front can say so. */
    public function test_a_user_i_blocked_still_shows_their_books(): void
    {
        Book::factory()->for($this->ane)->create();
        $this->viewer->blockedUsers()->attach($this->ane->id);

        $response = $this->getBooks($this->ane, $this->viewer)->assertOk();

        $response->assertJsonCount(1, 'data');
        $response->assertJsonPath('data.0.owner.blocked_by_me', true);
    }

    public function test_a_deleted_user_gets_404(): void
    {
        $this->ane->forceFill(['status' => 'deleted'])->save();

        $this->getBooks($this->ane)->assertNotFound();
    }

    public function test_a_user_that_does_not_exist_gets_404(): void
    {
        $this->getJson('/api/users/999999/books')->assertNotFound();
    }

    /** Their profile is still visible, but their books are not offered anywhere: an empty list, as in the catalogue. */
    public function test_a_suspended_users_books_are_not_listed(): void
    {
        Book::factory()->for($this->ane)->create();
        $this->ane->forceFill(['status' => 'suspended'])->save();

        $this->getBooks($this->ane, $this->viewer)->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_invalid_page_gets_422(): void
    {
        $this->getJson('/api/users/'.$this->ane->id.'/books?page=0')->assertUnprocessable();
    }
}
