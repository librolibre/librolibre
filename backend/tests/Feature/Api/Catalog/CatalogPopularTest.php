<?php

namespace Tests\Feature\Api\Catalog;

use App\Models\Block;
use App\Models\Book;
use App\Models\Offer;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * GET /catalog/popular: the titles most people have requested, among the books that can be requested now.
 */
class CatalogPopularTest extends TestCase
{
    use RefreshDatabase;

    private function book(string $title, int $requests = 0, array $attributes = []): Book
    {
        $book = Book::factory()->create(['title' => $title, 'author' => 'Nadie', ...$attributes]);
        $this->request($book, $requests);

        return $book;
    }

    private function request(Book $book, int $times, array $attributes = []): void
    {
        Offer::factory()->donation()->count($times)->create(['book_requested_id' => $book->id, ...$attributes]);
    }

    /** @return list<string> */
    private function titles(?User $as = null): array
    {
        if ($as !== null) {
            $this->withToken($as->createToken('test')->plainTextToken);
        }

        return $this->getJson('/api/catalog/popular')->assertOk()->json('data.*.title');
    }

    public function test_a_visitor_gets_the_most_requested_first_and_none_without_requests(): void
    {
        $this->book('Emma', 1);
        $patria = $this->book('Patria', 3, ['cover_url' => 'https://covers.example/1.jpg']);
        $this->book('Rayuela');

        $this->getJson('/api/catalog/popular')->assertOk()
            ->assertJsonPath('data.*.title', ['Patria', 'Emma'])
            ->assertJsonPath('data.0', [
                'title' => 'Patria',
                'author' => 'Nadie',
                'cover_url' => 'https://covers.example/1.jpg',
                'copies' => 1,
                'book_id' => $patria->id,
            ]);
    }

    public function test_copies_of_a_title_add_up_whatever_the_accents(): void
    {
        $this->book('Emma', 2);
        $this->book('Drácula', 2);
        $this->book('dracula', 1);

        $this->getJson('/api/catalog/popular')->assertOk()
            ->assertJsonPath('data.0.copies', 2)
            ->assertJsonPath('data.0.book_id', null)
            ->assertJsonPath('data.1.title', 'Emma');
    }

    public function test_one_person_counts_once(): void
    {
        $this->book('Emma', 2);
        $this->request($this->book('Patria'), 3, ['requester_id' => User::factory()->create()->id]);

        $this->assertSame(['Emma', 'Patria'], $this->titles());
    }

    public function test_only_titles_that_can_be_requested_now(): void
    {
        foreach (['reserved', 'delivered', 'paused'] as $status) {
            $this->book("Libro {$status}", 1)->forceFill(['status' => $status])->save();
        }
        $this->book('Emma', 1);
        $delivered = $this->book('Patria', 2);
        $delivered->forceFill(['status' => 'delivered'])->save();
        $otherCopy = $this->book('Patria');

        $this->getJson('/api/catalog/popular')->assertOk()
            ->assertJsonPath('data.*.title', ['Patria', 'Emma'])
            ->assertJsonPath('data.0.book_id', $otherCopy->id);
    }

    public function test_not_my_books_nor_those_of_a_blocked_user(): void
    {
        $me = User::factory()->create();
        $blocked = User::factory()->create();
        Block::factory()->create(['user_blocker_id' => $me->id, 'user_blocked_id' => $blocked->id]);
        $this->book('Mío', 1, ['user_id' => $me->id]);
        $this->book('Bloqueado', 1, ['user_id' => $blocked->id]);
        $this->book('Emma', 1);

        $this->assertSame(['Emma'], $this->titles($me));
    }

    public function test_seven_at_most(): void
    {
        foreach (range(1, 8) as $n) {
            $this->book("Libro {$n}", 1);
        }

        $this->assertCount(7, $this->titles());
    }
}
