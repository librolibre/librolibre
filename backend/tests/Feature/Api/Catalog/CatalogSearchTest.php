<?php

namespace Tests\Feature\Api\Catalog;

use App\Models\BindingType;
use App\Models\Block;
use App\Models\Book;
use App\Models\BookCondition;
use App\Models\Category;
use App\Models\Defect;
use App\Models\Language;
use App\Models\Offer;
use App\Models\OfferStatus;
use App\Models\Rating;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * GET /catalog (RF-13 a RF-19): search other users' books, for visitors and logged-in users.
 */
class CatalogSearchTest extends TestCase
{
    use RefreshDatabase;

    // Vitoria-Gasteiz, Bilbao (about 50 km away) and Donostia (about 75 km away)
    private const VITORIA = ['latitude' => 42.85, 'longitude' => -2.67];

    private const BILBAO = ['latitude' => 43.26, 'longitude' => -2.93];

    private const DONOSTIA = ['latitude' => 43.32, 'longitude' => -1.98];

    /** @return list<int> */
    private function ids($response): array
    {
        return $response->assertOk()->json('data.*.id');
    }

    // public function test_only_available_and_reserved_books_are_listed(): void
    // {
    //     $available = Book::factory()->create();
    //     $reserved = Book::factory()->status('reserved')->create();
    //     foreach (['locked', 'delivered', 'paused', 'hidden', 'withdrawn'] as $status) {
    //         Book::factory()->status($status)->create();
    //     }
    //
    //     $ids = $this->ids($this->getJson('/api/catalog'));
    //
    //     $this->assertEqualsCanonicalizing([$available->id, $reserved->id], $ids);
    // }

    // Los libros ofrecidos sí se pueden solicitar (RN-07) - Laurence
    public function test_only_available_locked_and_reserved_books_are_listed(): void
    {
        $available = Book::factory()->create();
        $locked = Book::factory()->status('locked')->create();
        $reserved = Book::factory()->status('reserved')->create();
        foreach (['delivered', 'paused', 'hidden', 'withdrawn'] as $status) {
            Book::factory()->status($status)->create();
        }

        $ids = $this->ids($this->getJson('/api/catalog'));

        $this->assertEqualsCanonicalizing([$available->id, $locked->id, $reserved->id], $ids);
    }

    // public function test_books_of_suspended_owners_are_not_listed(): void
    // {
    //     $visible = Book::factory()->create();
    //     Book::factory()->for(User::factory()->state(['status' => 'suspended']))->create();
    //
    //     $this->assertSame([$visible->id], $this->ids($this->getJson('/api/catalog')));
    // }

    // También los propietarios eliminados (#150) - Laurence
    /** @return array<string, array{string}> */
    public static function inactiveOwners(): array
    {
        return [
            'suspended' => ['suspended'],
            'deleted' => ['deleted'],
        ];
    }

    #[DataProvider('inactiveOwners')]
    public function test_books_of_suspended_or_deleted_owners_are_not_listed(string $status): void
    {
        $visible = Book::factory()->create();
        Book::factory()->for(User::factory()->state(['status' => $status]))->create();

        $this->assertSame([$visible->id], $this->ids($this->getJson('/api/catalog')));
    }

    // Un código de categoría o de idioma que no existe es un error, no una lista vacía (#150) - Laurence
    /** @return array<string, array{string}> */
    public static function unknownCodes(): array
    {
        return [
            'category' => ['category'],
            'language' => ['language'],
        ];
    }

    #[DataProvider('unknownCodes')]
    public function test_unknown_category_or_language_is_422(string $filter): void
    {
        Category::firstOrCreate(['code' => 'novel'], ['name' => 'Novela']);
        Language::firstOrCreate(['code' => 'es'], ['name' => 'Español']);

        $this->getJson("/api/catalog?{$filter}=not_a_code")
            ->assertUnprocessable()
            ->assertJsonValidationErrors(["{$filter}.0"]);
        // A code that exists is still fine
        $this->getJson('/api/catalog?'.($filter === 'category' ? 'category=novel' : 'language=es'))->assertOk();
    }

    public function test_a_visitor_gets_no_distance(): void
    {
        Book::factory()->create();

        $response = $this->getJson('/api/catalog')->assertOk();

        $this->assertArrayNotHasKey('distance_km', $response->json('data.0'));
        $this->assertArrayNotHasKey('blocked_by_me', $response->json('data.0.owner'));
    }

    public function test_own_books_and_blocked_users_books_are_not_listed(): void
    {
        $me = User::factory()->create();
        $iBlocked = User::factory()->create();
        $blockedMe = User::factory()->create();
        $visible = Book::factory()->create();
        Book::factory()->for($me)->create();
        Book::factory()->for($iBlocked)->create();
        Book::factory()->for($blockedMe)->create();
        Block::factory()->create(['user_blocker_id' => $me->id, 'user_blocked_id' => $iBlocked->id]);
        Block::factory()->create(['user_blocker_id' => $blockedMe->id, 'user_blocked_id' => $me->id]);

        $response = $this->actingAs($me)->getJson('/api/catalog');

        $this->assertSame([$visible->id], $this->ids($response));
        $this->assertFalse($response->json('data.0.is_mine'));
        $this->assertFalse($response->json('data.0.owner.blocked_by_me'));
    }

    // public function test_q_searches_title_and_author_ignoring_case_but_not_isbn(): void
    // {
    //     $byTitle = Book::factory()->create(['title' => 'Obabakoak', 'author' => 'Bernardo Atxaga']);
    //     $byAuthor = Book::factory()->create(['title' => 'Otra cosa', 'author' => 'Anjel Obaba']);
    //     Book::factory()->create(['title' => 'Nada', 'author' => 'Nadie', 'isbn' => '9788400000000']);
    //
    //     $this->assertEqualsCanonicalizing([$byTitle->id, $byAuthor->id], $this->ids($this->getJson('/api/catalog?q=OBABA')));
    //     $this->assertSame([], $this->ids($this->getJson('/api/catalog?q=9788400000000')));
    // }

    // q también busca por ISBN, como dice el contrato - Laurence
    public function test_q_searches_title_and_author_ignoring_case(): void
    {
        $byTitle = Book::factory()->create(['title' => 'Obabakoak', 'author' => 'Bernardo Atxaga']);
        $byAuthor = Book::factory()->create(['title' => 'Otra cosa', 'author' => 'Anjel Obaba']);
        Book::factory()->create(['title' => 'Nada', 'author' => 'Nadie']);

        $this->assertEqualsCanonicalizing([$byTitle->id, $byAuthor->id], $this->ids($this->getJson('/api/catalog?q=OBABA')));
    }

    // Sin distinguir tildes, en los dos sentidos - Laurence
    public function test_q_ignores_accents(): void
    {
        $book = Book::factory()->create(['title' => 'Cien años de soledad', 'author' => 'Gabriel García Márquez']);
        Book::factory()->create(['title' => 'Nada', 'author' => 'Nadie']);

        // Without accents finds the accented author, and with them too
        $this->assertSame([$book->id], $this->ids($this->getJson('/api/catalog?q=garcia marquez')));
        $this->assertSame([$book->id], $this->ids($this->getJson('/api/catalog?q='.urlencode('GARCÍA'))));
    }

    // El ISBN se busca limpio, con o sin guiones - Laurence
    public function test_q_finds_a_book_by_isbn(): void
    {
        $book = Book::factory()->create(['title' => 'Don Quijote', 'isbn' => '9788420412146']);
        Book::factory()->create(['title' => 'Nada', 'author' => 'Nadie', 'isbn' => '9788400000000']);

        $this->assertSame([$book->id], $this->ids($this->getJson('/api/catalog?q=9788420412146')));
        $this->assertSame([$book->id], $this->ids($this->getJson('/api/catalog?q=978-84-204-1214-6')));
    }

    public function test_q_treats_percent_as_a_literal_character(): void
    {
        $match = Book::factory()->create(['title' => '100% Vegano']);
        Book::factory()->create(['title' => '1000 recetas']);

        $this->assertSame([$match->id], $this->ids($this->getJson('/api/catalog?q='.urlencode('100%'))));
    }

    public function test_filters_by_category_language_and_binding_type(): void
    {
        $novel = Category::firstOrCreate(['code' => 'novel'], ['name' => 'Novela']);
        $essay = Category::firstOrCreate(['code' => 'essay'], ['name' => 'Ensayo']);
        $basque = Language::firstOrCreate(['code' => 'eu'], ['name' => 'Euskera']);
        $hardcover = BindingType::firstOrCreate(['code' => 'hardcover'], ['name' => 'Tapa dura']);

        $match = Book::factory()->create(['language_id' => $basque->id, 'binding_type_id' => $hardcover->id]);
        $match->categories()->attach($novel);
        $otherCategory = Book::factory()->create(['language_id' => $basque->id, 'binding_type_id' => $hardcover->id]);
        $otherCategory->categories()->attach($essay);
        Book::factory()->create(['binding_type_id' => $hardcover->id])->categories()->attach($novel);
        Book::factory()->create(['language_id' => $basque->id])->categories()->attach($novel);

        $ids = $this->ids($this->getJson('/api/catalog?category=novel&language=eu&binding_type=hardcover'));

        $this->assertSame([$match->id], $ids);
    }

    public function test_several_values_of_a_filter_find_the_books_with_any_of_them(): void
    {
        $books = [];
        foreach (['fantasy' => 'es', 'horror' => 'eu', 'essay' => 'en'] as $category => $language) {
            $books[$category] = Book::factory()->create([
                'language_id' => Language::firstOrCreate(['code' => $language], ['name' => $language])->id,
                'binding_type_id' => BindingType::firstOrCreate(
                    ['code' => ['fantasy' => 'pocket', 'horror' => 'hardcover', 'essay' => 'paperback'][$category]],
                    ['name' => $category],
                )->id,
            ]);
            $books[$category]->categories()->attach(Category::firstOrCreate(['code' => $category], ['name' => $category]));
        }
        // In both categories, but listed once
        $books['horror']->categories()->attach(Category::firstWhere('code', 'fantasy'));
        $fantasyAndHorror = [$books['fantasy']->id, $books['horror']->id];
        $ids = fn (string $query) => $this->ids($this->getJson('/api/catalog?'.$query));

        $this->assertEqualsCanonicalizing($fantasyAndHorror, $ids('category[]=fantasy&category[]=horror'));
        $this->assertEqualsCanonicalizing($fantasyAndHorror, $ids('language[]=es&language[]=eu'));
        $this->assertEqualsCanonicalizing($fantasyAndHorror, $ids('binding_type[]=pocket&binding_type[]=hardcover'));
        // Different filters still have to match at the same time
        $this->assertSame([$books['horror']->id], $ids('category[]=fantasy&category[]=horror&language[]=eu&language[]=en'));
    }

    public function test_one_wrong_value_among_several_is_422(): void
    {
        Category::firstOrCreate(['code' => 'novel'], ['name' => 'Novela']);

        $this->getJson('/api/catalog?category[]=novel&category[]=nope&language[][]=es&binding_type[]=scroll')
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['category.1', 'language.0', 'binding_type.0'])
            ->assertJsonMissingValidationErrors(['category.0']);
    }

    public function test_min_condition_returns_that_condition_or_better(): void
    {
        $books = [];
        foreach (['new' => 'Nuevo', 'very_good' => 'Muy bueno', 'good' => 'Bueno', 'acceptable' => 'Aceptable'] as $code => $name) {
            $condition = BookCondition::firstOrCreate(['code' => $code], ['name' => $name]);
            $books[$code] = Book::factory()->create(['condition_id' => $condition->id])->id;
        }

        $ids = $this->ids($this->getJson('/api/catalog?min_condition=very_good'));

        $this->assertEqualsCanonicalizing([$books['new'], $books['very_good']], $ids);
    }

    public function test_exclude_defects_leaves_out_books_with_any_of_them(): void
    {
        $underlining = Defect::firstOrCreate(['code' => 'underlining'], ['name' => 'Subrayados']);
        $odor = Defect::firstOrCreate(['code' => 'odor'], ['name' => 'Olor']);
        $doodles = Defect::firstOrCreate(['code' => 'doodles'], ['name' => 'Garabatos']);
        $clean = Book::factory()->create();
        $withDoodles = Book::factory()->create();
        $withDoodles->defects()->attach($doodles);
        Book::factory()->create()->defects()->attach($underlining);
        Book::factory()->create()->defects()->attach($odor);

        $ids = $this->ids($this->getJson('/api/catalog?exclude_defects[]=underlining&exclude_defects[]=odor'));

        $this->assertEqualsCanonicalizing([$clean->id, $withDoodles->id], $ids);
    }

    /** has_defects=1: only books with at least one defect. */
    public function test_has_defects_1_lists_only_books_with_defects(): void
    {
        $clean = Book::factory()->create();
        $withDefect = Book::factory()->create();
        $withDefect->defects()->attach(Defect::firstOrCreate(['code' => 'odor'], ['name' => 'Olor']));

        $ids = $this->ids($this->getJson('/api/catalog?has_defects=1'));

        $this->assertSame([$withDefect->id], $ids);
        $this->assertNotContains($clean->id, $ids);
    }

    /** has_defects=0: only books without any defect. */
    public function test_has_defects_0_lists_only_books_without_defects(): void
    {
        $clean = Book::factory()->create();
        Book::factory()->create()->defects()->attach(Defect::firstOrCreate(['code' => 'odor'], ['name' => 'Olor']));

        $this->assertSame([$clean->id], $this->ids($this->getJson('/api/catalog?has_defects=0')));
    }

    /** Without has_defects nothing is filtered; a value that isn't a boolean is 422. */
    public function test_has_defects_is_optional_and_must_be_a_boolean(): void
    {
        Book::factory()->create();
        Book::factory()->create()->defects()->attach(Defect::firstOrCreate(['code' => 'odor'], ['name' => 'Olor']));

        $this->assertCount(2, $this->ids($this->getJson('/api/catalog')));
        $this->getJson('/api/catalog?has_defects=maybe')
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['has_defects']);
    }

    public function test_is_donation_and_year_range(): void
    {
        $match = Book::factory()->donation()->create(['publication_year' => 2000]);
        Book::factory()->create(['publication_year' => 2000]);
        Book::factory()->donation()->create(['publication_year' => 1980]);
        Book::factory()->donation()->create(['publication_year' => 2020]);

        $ids = $this->ids($this->getJson('/api/catalog?is_donation=1&year_min=1990&year_max=2010'));

        $this->assertSame([$match->id], $ids);
        // false does not filter: trade-only and donation books
        $this->assertCount(4, $this->ids($this->getJson('/api/catalog?is_donation=0')));
    }

    public function test_distance_is_computed_filtered_and_sorted(): void
    {
        $me = User::factory()->create(self::VITORIA);
        $far = Book::factory()->for(User::factory()->state(self::DONOSTIA))->create();
        $near = Book::factory()->for(User::factory()->state(self::BILBAO))->create();
        $noLocation = Book::factory()->create();

        $response = $this->actingAs($me)->getJson('/api/catalog?sort=distance');

        // Nearest first; the owner without a location goes last, with a null distance
        $this->assertSame([$near->id, $far->id, $noLocation->id], $this->ids($response));
        $this->assertEqualsWithDelta(50, $response->json('data.0.distance_km'), 5);
        $this->assertNull($response->json('data.2.distance_km'));

        $ids = $this->ids($this->actingAs($me)->getJson('/api/catalog?max_distance=60'));
        $this->assertSame([$near->id], $ids);
    }

    // public function test_distance_needs_a_location(): void
    // {
    //     $noLocation = User::factory()->create();
    //
    //     $this->getJson('/api/catalog?max_distance=10')->assertUnprocessable()->assertJsonValidationErrors('max_distance');
    //     $this->actingAs($noLocation)->getJson('/api/catalog?sort=distance')->assertUnprocessable()->assertJsonValidationErrors('sort');
    // }

    // Sin ubicación se ordena por fecha (CU-04, 1a) - Laurence
    public function test_sort_by_distance_without_a_location_is_newest(): void
    {
        $older = Book::factory()->for(User::factory()->state(self::BILBAO))->create(['created_at' => now()->subDay()]);
        $newer = Book::factory()->for(User::factory()->state(self::DONOSTIA))->create(['created_at' => now()]);

        // A visitor has no location either
        $this->assertSame([$newer->id, $older->id], $this->ids($this->getJson('/api/catalog?sort=distance')));
        $this->assertSame(
            [$newer->id, $older->id],
            $this->ids($this->actingAs(User::factory()->create())->getJson('/api/catalog?sort=distance')),
        );
    }

    // Sin ubicación max_distance se ignora y la búsqueda funciona igual (CU-04, 1a) - Laurence
    public function test_max_distance_without_a_location_is_ignored(): void
    {
        $near = Book::factory()->for(User::factory()->state(self::BILBAO))->create();
        $far = Book::factory()->for(User::factory()->state(self::DONOSTIA))->create();

        $this->assertEqualsCanonicalizing([$near->id, $far->id], $this->ids($this->getJson('/api/catalog?max_distance=10')));
        $this->assertEqualsCanonicalizing(
            [$near->id, $far->id],
            $this->ids($this->actingAs(User::factory()->create())->getJson('/api/catalog?max_distance=10')),
        );
    }

    public function test_a_user_without_location_gets_a_null_distance(): void
    {
        Book::factory()->for(User::factory()->state(self::BILBAO))->create();

        $response = $this->actingAs(User::factory()->create())->getJson('/api/catalog')->assertOk();

        $this->assertArrayHasKey('distance_km', $response->json('data.0'));
        $this->assertNull($response->json('data.0.distance_km'));
    }

    public function test_sort_by_title_and_default_newest(): void
    {
        $b = Book::factory()->create(['title' => 'B', 'created_at' => now()->subDays(2)]);
        $c = Book::factory()->create(['title' => 'C', 'created_at' => now()]);
        $a = Book::factory()->create(['title' => 'A', 'created_at' => now()->subDay()]);

        $this->assertSame([$a->id, $b->id, $c->id], $this->ids($this->getJson('/api/catalog?sort=title')));
        $this->assertSame([$c->id, $a->id, $b->id], $this->ids($this->getJson('/api/catalog')));
    }

    public function test_paginates_by_twenty(): void
    {
        Book::factory()->count(21)->create();

        $response = $this->getJson('/api/catalog?page=2')->assertOk();

        $this->assertCount(1, $response->json('data'));
        $this->assertSame(21, $response->json('meta.total'));
        $this->assertSame(20, $response->json('meta.per_page'));
    }

    public function test_book_shape_with_relations_and_owner_stats(): void
    {
        $owner = User::factory()->create(['username' => 'Ane']);
        $owner->languages()->attach(Language::firstOrCreate(['code' => 'eu'], ['name' => 'Euskera']));
        $book = Book::factory()->for($owner)->create(['cover_url' => 'https://covers.example/1.jpg']);
        $book->categories()->attach(Category::firstOrCreate(['code' => 'novel'], ['name' => 'Novela']));
        $book->defects()->attach(Defect::firstOrCreate(['code' => 'odor'], ['name' => 'Olor']));
        $book->photos()->create(['path' => 'books/1.jpg', 'position' => 0]);

        // One completed exchange where Ane owned the requested book, rated 4 by the requester
        $completed = OfferStatus::firstOrCreate(['code' => 'completed'], ['name' => 'Completada']);
        $offer = Offer::factory()->create([
            'book_requested_id' => Book::factory()->for($owner)->status('delivered')->create()->id,
            'offer_status_id' => $completed->id,
        ]);
        // Rating::factory()->create(['offer_id' => $offer->id, 'score' => 4]);
        // Una valoración solo se publica cuando las dos partes han valorado (RN-13) - Laurence
        $rating = Rating::factory()->create(['offer_id' => $offer->id, 'score' => 4]);
        Rating::factory()->create([
            'offer_id' => $offer->id,
            'user_rater_id' => $rating->user_rated_id,
            'user_rated_id' => $rating->user_rater_id,
            'score' => 5,
        ]);

        $response = $this->getJson('/api/catalog?q='.urlencode($book->title))->assertOk();

        $response->assertJsonPath('data.0.cover_url', 'https://covers.example/1.jpg')
            ->assertJsonPath('data.0.categories.0.code', 'novel')
            // ->assertJsonPath('data.0.language', 'es')
            // Ahora llega con código y nombre, como las categorías - Laurence
            ->assertJsonPath('data.0.language', ['code' => 'es', 'name' => 'Español'])
            // ->assertJsonPath('data.0.binding_type', 'paperback')
            ->assertJsonPath('data.0.binding_type', ['code' => 'paperback', 'name' => 'Tapa blanda'])
            // ->assertJsonPath('data.0.condition', 'good')
            ->assertJsonPath('data.0.condition', ['code' => 'good', 'name' => 'Bueno'])
            // ->assertJsonPath('data.0.defects', ['odor'])
            ->assertJsonPath('data.0.defects', [['code' => 'odor', 'name' => 'Olor']])
            ->assertJsonPath('data.0.status', 'available')
            ->assertJsonPath('data.0.owner.username', 'Ane')
            ->assertJsonPath('data.0.owner.languages', ['eu'])
            ->assertJsonPath('data.0.owner.average_rating', 4)
            ->assertJsonPath('data.0.owner.ratings_count', 1)
            ->assertJsonPath('data.0.owner.exchanges_count', 1);
        $this->assertStringEndsWith('books/1.jpg', $response->json('data.0.photos.0.url'));
    }

    /** The number of queries does not grow with the number of books (no N+1). */
    public function test_query_count_does_not_grow_with_results(): void
    {
        $viewer = User::factory()->create(self::VITORIA);
        Book::factory()->create();

        DB::enableQueryLog();
        $this->actingAs($viewer)->getJson('/api/catalog')->assertOk();
        $withOne = count(DB::getQueryLog());

        Book::factory()->count(5)->create();
        DB::flushQueryLog();
        $this->actingAs($viewer)->getJson('/api/catalog')->assertOk();
        $withSix = count(DB::getQueryLog());

        $this->assertSame($withOne, $withSix);
    }
}
