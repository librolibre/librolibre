<?php

namespace Tests\Feature\Api;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Override;
use Tests\TestCase;

/**
 * A record that doesn't exist (route model binding) answers 404 with a plain message (NotFound in the contract),
 * never Laravel's "No query results for model [App\Models\Book] 42", which shows our class names.
 * Run with debug off, as in production: with debug on Laravel adds the exception details anyway.
 */
class NotFoundMessageTest extends TestCase
{
    use RefreshDatabase;

    private const MESSAGE = 'El recurso no existe o no es visible para el usuario.';

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();

        config(['app.debug' => false]);
    }

    /** A missing book in a logged-in route (#45). */
    public function test_missing_book(): void
    {
        $token = User::factory()->create()->createToken('test')->plainTextToken;

        $this->withToken($token)
            ->postJson('/api/books/999999/pause')
            ->assertNotFound()
            ->assertExactJson(['message' => self::MESSAGE]);
    }

    /** A missing user in a public route (#27). */
    public function test_missing_user(): void
    {
        $this->getJson('/api/users/999999')
            ->assertNotFound()
            ->assertExactJson(['message' => self::MESSAGE]);
    }

    /** A route that doesn't exist is not a missing record: Laravel's own 404, untouched. */
    public function test_unknown_route_is_not_changed(): void
    {
        $this->getJson('/api/no-such-route')
            ->assertNotFound()
            ->assertJsonMissing(['message' => self::MESSAGE]);
    }
}
