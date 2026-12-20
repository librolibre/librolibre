<?php

namespace Tests\Feature\Api\Catalog;

use App\Models\Book;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * GET /catalog/autocomplete: the search box's drop-down. The 6 best titles among the books GET /catalog finds with the
 * same text, one line per title, and how many there are in all for «Ver todos los resultados».
 */
class CatalogAutocompleteTest extends TestCase
{
    use RefreshDatabase;

    private function suggest(string $q, ?User $as = null, string $more = ''): TestResponse
    {
        return $this->getAs('catalog/autocomplete?q='.urlencode($q).$more, $as);
    }

    private function getAs(string $url, ?User $as): TestResponse
    {
        $this->app['auth']->forgetGuards();
        $request = $as === null ? $this->withoutToken() : $this->withToken($as->createToken('test')->plainTextToken);

        return $request->getJson('/api/'.$url);
    }

    private function book(string $title, string $author = 'Nadie', array $attributes = []): Book
    {
        return Book::factory()->create(['title' => $title, 'author' => $author, ...$attributes]);
    }

    /** @return list<string> */
    private function titles(string $q): array
    {
        return $this->suggest($q)->assertOk()->json('data.*.title');
    }

    public function test_a_visitor_gets_just_what_a_line_needs(): void
    {
        $book = $this->book('Patria', 'Fernando Aramburu', ['cover_url' => 'https://covers.example/1.jpg']);

        $this->suggest('pat')->assertOk()->assertExactJson([
            'data' => [[
                'title' => 'Patria',
                'author' => 'Fernando Aramburu',
                'cover_url' => 'https://covers.example/1.jpg',
                'copies' => 1,
                'book_id' => $book->id,
            ]],
            'meta' => ['total' => 1],
        ]);
    }

    // ------------------------------------------------------------------ what matches

    /** From the first letter, anywhere in the title or the author, whatever the accents and the capitals. */
    #[DataProvider('texts')]
    public function test_it_matches_anywhere(string $q): void
    {
        $this->book('Cien años de soledad', 'Gabriel García Márquez', ['isbn' => '9788497592208']);
        $this->book('Emma', 'Zyx');

        $this->assertSame(['Cien años de soledad'], $this->titles($q));
    }

    public static function texts(): array
    {
        return [
            'one letter' => ['c'], 'start' => ['cien'], 'middle of a word' => ['oleda'], 'several words' => ['años de sol'],
            'author without accents' => ['garcia m'], 'capitals' => ['SOLEDAD'], 'ISBN' => ['978-84-9759-220-8'],
        ];
    }

    /** What the user types is text, not wildcards. */
    public function test_wildcards_are_just_text(): void
    {
        $this->book('Patria');
        $this->book('El 100% de ti');

        $this->assertSame(['El 100% de ti'], $this->titles('%'));
        $this->assertSame([], $this->titles('_'));
        $this->assertSame([], $this->titles("'"));
        $this->assertSame([], $this->titles('\\'));
    }

    public function test_nothing_found_is_an_empty_list(): void
    {
        $this->suggest('zzz')->assertOk()->assertExactJson(['data' => [], 'meta' => ['total' => 0]]);
    }

    #[DataProvider('invalidTexts')]
    public function test_the_text_is_required(string $query): void
    {
        $this->getJson('/api/catalog/autocomplete'.$query)->assertUnprocessable()->assertJsonValidationErrors('q');
    }

    public static function invalidTexts(): array
    {
        return [[''], ['?q='], ['?q=%20%20'], ['?q='.str_repeat('a', 256)]];
    }

    // ------------------------------------------------------------------ the best ones first

    public function test_the_best_matches_go_first(): void
    {
        $this->book('Desolación', 'Nadie');            // only contains it
        $this->book('Emma', 'Marta Solana');           // a word of the author starts with it
        $this->book('Hacia el sol', 'Nadie');          // a word of the title starts with it
        $this->book('Soldados de Salamina', 'Nadie');  // the title starts with it
        $this->book('Ana', 'Crisol');                  // only the author contains it

        $this->assertSame(['Soldados de Salamina', 'Hacia el sol', 'Emma', 'Desolación', 'Ana'], $this->titles('sol'));
    }

    public function test_at_most_six_and_the_total_of_all(): void
    {
        foreach (range(1, 8) as $n) {
            $this->book("Libro {$n}");
        }

        $response = $this->suggest('libro')->assertJsonCount(6, 'data')->assertJsonPath('meta.total', 8);
        $this->assertSame('Libro 1', $response->json('data.0.title'));
    }

    /** Several neighbours have it: one line, without a single book to open. Same title by someone else is another line. */
    public function test_copies_of_the_same_book_are_one_line(): void
    {
        $this->book('Orgullo y prejuicio', 'Jane Austen', ['cover_url' => null]);
        $this->book('Orgullo y Prejuicio', 'Jane Austen', ['cover_url' => 'https://covers.example/2.jpg']);
        $other = $this->book('Orgullo y prejuicio', 'Otra Autora', ['cover_url' => null]);

        $response = $this->suggest('orgullo')->assertJsonCount(2, 'data')->assertJsonPath('meta.total', 3);

        $response->assertJsonPath('data.0.copies', 2);
        $response->assertJsonPath('data.0.book_id', null);
        $response->assertJsonPath('data.0.cover_url', 'https://covers.example/2.jpg');
        $response->assertJsonPath('data.1.author', 'Otra Autora');
        $response->assertJsonPath('data.1.book_id', $other->id);
    }

    // ------------------------------------------------------------------ the same books as the catalogue

    /** «Ver todos los resultados» must keep its promise: hidden, blocked or my own books don't count here either. */
    public function test_it_finds_the_same_books_as_the_catalogue(): void
    {
        $viewer = User::factory()->create(['latitude' => 42.85, 'longitude' => -2.68]);
        $blocked = User::factory()->create();
        $viewer->blockedUsers()->attach($blocked->id);
        $owners = [User::factory()->create(), $viewer, $blocked, User::factory()->create(['status' => 'suspended'])];
        foreach ($owners as $n => $owner) {
            $this->book("Momo {$n}", attributes: ['user_id' => $owner->id]);
        }
        foreach (['locked', 'reserved', 'paused', 'hidden', 'withdrawn', 'delivered'] as $status) {
            Book::factory()->status($status)->create(['title' => "Momo {$status}"]);
        }
        Book::factory()->donation()->create(['title' => 'Momo gratis']);

        foreach ([[null, ''], [$viewer, ''], [$viewer, '&is_donation=1'], [$viewer, '&max_distance=5']] as [$who, $more]) {
            $catalogue = $this->getAs('catalog?q=momo'.$more, $who)->assertOk();
            $suggestions = $this->suggest('momo', $who, $more)->assertOk();

            $this->assertSame($catalogue->json('meta.total'), $suggestions->json('meta.total'));
            $this->assertEqualsCanonicalizing($catalogue->json('data.*.title'), $suggestions->json('data.*.title'));
        }
    }

    /** It runs on every key: one query for a visitor, however many books there are. */
    public function test_it_is_a_single_query(): void
    {
        Book::factory()->count(10)->create(['title' => 'Momo']);
        DB::enableQueryLog();

        $this->suggest('mo')->assertOk();

        $this->assertCount(1, DB::getQueryLog());
    }
}
