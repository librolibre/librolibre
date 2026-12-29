<?php

namespace Tests\Feature\Api\Catalog;

use App\Models\Book;
use App\Models\BookPhoto;
use App\Models\Category;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * GET /catalog/map (RF-17, HU-12, CU-04 3b): the books of GET /catalog as markers, without pages, at most 200.
 * Each filter is tested in CatalogSearchTest; here, that the map uses them too.
 */
class CatalogMapTest extends TestCase
{
    use RefreshDatabase;

    private User $ane;

    protected function setUp(): void
    {
        parent::setUp();

        $this->ane = $this->userAt(42.85, -2.67);
    }

    private function userAt(?float $latitude, ?float $longitude): User
    {
        return User::factory()->create(['latitude' => $latitude, 'longitude' => $longitude]);
    }

    private function map(string $query = '', ?User $as = null): TestResponse
    {
        return $this->getAs('catalog/map'.$query, $as);
    }

    private function getAs(string $url, ?User $as): TestResponse
    {
        $this->app['auth']->forgetGuards();
        $request = $as === null ? $this->withoutToken() : $this->withToken($as->createToken('test')->plainTextToken);

        return $request->getJson('/api/'.$url);
    }

    /** A visitor gets just what a marker needs, with the owner's approximate location. */
    public function test_a_visitor_gets_the_markers(): void
    {
        $book = Book::factory()->for($this->ane)->create(['title' => 'Patria', 'cover_url' => 'https://covers.example/1.jpg']);

        $this->map()->assertOk()->assertExactJson(['data' => [[
            'book_id' => $book->id,
            'title' => 'Patria',
            'cover_url' => 'https://covers.example/1.jpg',
            'status' => 'available',
            'location' => ['latitude' => 42.85, 'longitude' => -2.67],
        ]]]);
    }

    /** Never more precise than 2 decimals (about 1 km), whatever was saved. */
    public function test_the_location_is_never_more_precise_than_one_kilometre(): void
    {
        Book::factory()->for($this->userAt(43.263012, -2.934985))->create();

        $this->map()->assertJsonPath('data.0.location', ['latitude' => 43.26, 'longitude' => -2.93]);
    }

    public function test_books_without_a_cover_use_their_first_photo(): void
    {
        Storage::fake(config('filesystems.photos_disk'));
        $book = Book::factory()->for($this->ane)->create(['cover_url' => null]);
        BookPhoto::factory()->for($book)->create(['path' => 'books/second.jpg', 'position' => 2]);
        BookPhoto::factory()->for($book)->create(['path' => 'books/first.jpg', 'position' => 1]);
        $plain = Book::factory()->for($this->ane)->create(['cover_url' => null]);

        $covers = collect($this->map()->json('data'))->pluck('cover_url', 'book_id');

        $this->assertStringEndsWith('books/first.jpg', $covers[$book->id]);
        $this->assertNull($covers[$plain->id]);
    }

    public function test_owners_without_a_location_are_not_on_the_map(): void
    {
        Book::factory()->for($this->userAt(null, null))->create();

        $this->map()->assertOk()->assertExactJson(['data' => []]);
    }

    // ------------------------------------------------------------------ the same books as the list

    /** For a visitor and for a user, with each kind of filter: the map shows what the list shows. */
    #[DataProvider('queries')]
    public function test_the_map_shows_the_same_books_as_the_list(string $query): void
    {
        $viewer = $this->userAt(42.85, -2.68);
        $blocked = $this->userAt(42.85, -2.67);
        $viewer->blockedUsers()->attach($blocked->id);
        $far = $this->userAt(43.32, -1.98);
        $novel = Category::create(['code' => 'novel', 'name' => 'Novela']);
        foreach ([$viewer, $blocked, $far, User::factory()->create(['status' => 'suspended', 'latitude' => 42.85, 'longitude' => -2.67])] as $owner) {
            Book::factory()->for($owner)->create(['title' => 'Canción de hielo']);
        }
        foreach (['available', 'locked', 'reserved', 'paused', 'hidden', 'withdrawn', 'delivered'] as $status) {
            Book::factory()->for($this->ane)->status($status)->create(['title' => 'Canción triste', 'publication_year' => 1990])->categories()->attach($novel);
        }
        Book::factory()->for($this->ane)->donation()->create(['title' => 'Otro', 'publication_year' => 2020]);

        foreach ([null, $viewer] as $who) {
            $list = $this->getAs('catalog'.$query, $who)->assertOk()->json('data.*.id');
            $this->assertNotEmpty($list);
            $this->assertEqualsCanonicalizing($list, $this->map($query, $who)->assertOk()->json('data.*.book_id'));
        }
    }

    public static function queries(): array
    {
        return [
            'no filters' => [''],
            'text without accents' => ['?q=cancion'],
            'category' => ['?category=novel'],
            'donations' => ['?is_donation=1'],
            'years' => ['?year_min=1980&year_max=2000'],
            'distance' => ['?max_distance=5'],
            'several, with the list\'s own sort and page' => ['?q=cancion&category=novel&sort=title&page=1'],
        ];
    }

    public function test_invalid_filters_get_422(): void
    {
        $this->map('?category=no-existe&max_distance=-1')->assertUnprocessable()->assertJsonValidationErrors(['category.0', 'max_distance']);
    }

    // ------------------------------------------------------------------ at most 200

    /** Too many: the nearest to me are the ones that stay. */
    public function test_at_most_200_the_nearest_first(): void
    {
        Book::factory()->count(200)->for($this->userAt(43.32, -1.98))->create();
        $near = Book::factory()->for($this->ane)->create(['created_at' => now()->subYear()]);

        $ids = $this->map('', $this->userAt(42.85, -2.68))->assertJsonCount(200, 'data')->json('data.*.book_id');

        $this->assertSame($near->id, $ids[0]);
    }

    /** A visitor has nowhere to measure from: the newest. */
    public function test_at_most_200_the_newest_for_a_visitor(): void
    {
        $old = Book::factory()->for($this->ane)->create(['created_at' => now()->subYear()]);
        Book::factory()->count(200)->for($this->ane)->create();

        $this->assertNotContains($old->id, $this->map()->assertJsonCount(200, 'data')->json('data.*.book_id'));
    }

    /** The number of queries doesn't grow with the number of markers. */
    public function test_it_does_not_query_per_marker(): void
    {
        $count = function (): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->map()->assertOk();

            return count(DB::getQueryLog());
        };
        Book::factory()->for($this->ane)->create();
        $one = $count();
        Book::factory()->count(10)->for($this->ane)->create();

        $this->assertSame($one, $count());
    }
}
