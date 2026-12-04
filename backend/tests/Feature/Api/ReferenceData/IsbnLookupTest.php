<?php

namespace Tests\Feature\Api\ReferenceData;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * GET /isbn/{isbn} (#39, RF-06, RF-08): the book's data from Open Library, so the user doesn't type it.
 * Expected shape: IsbnLookup in docs/api/openapi.yaml (found, isbn, title, author, publisher,
 * publication_year, page_count, cover_url).
 *
 * Open Library is ALWAYS faked (Http::fake + Http::preventStrayRequests): the tests never hit the internet,
 * so they are fast, they work offline and they don't depend on Open Library's data or uptime.
 *
 * Rule of the endpoint: whatever happens on Open Library's side, the answer is 200 (found: true or false),
 * never 500. Only a malformed ISBN (our side) is 422.
 */
class IsbnLookupTest extends TestCase
{
    use RefreshDatabase;

    private string $token;

    protected function setUp(): void
    {
        parent::setUp();

        // Any call to a URL that is not faked fails the test, so nothing ever reaches the real Open Library
        Http::preventStrayRequests();

        $this->token = User::factory()->create()->createToken('test')->plainTextToken;
    }

    /**
     * What Open Library's books API (api/books?bibkeys=ISBN:…&format=json&jscmd=data) returns for a known ISBN,
     * trimmed to the fields we use. Real shape, checked on 2026-11-26. $changes replaces or adds fields of the book.
     *
     * @param  array<string, mixed>  $changes
     * @return array<string, mixed>
     */
    private function openLibraryBook(string $isbn = '9788420412146', array $changes = []): array
    {
        return [
            "ISBN:$isbn" => array_merge([
                'title' => 'Don Quijote de la Mancha',
                'authors' => [['name' => 'Miguel de Cervantes Saavedra']],
                'publishers' => [['name' => 'Real Academia Española / Alfaguara']],
                'publish_date' => '2015',
                'number_of_pages' => 1249,
                'cover' => ['large' => 'https://covers.openlibrary.org/b/id/12345-L.jpg'],
            ], $changes),
        ];
    }

    /**
     * Every call to Open Library answers with this body (an array becomes JSON).
     *
     * @param  array<string, mixed>|string  $body
     */
    private function fakeOpenLibrary(array|string $body, int $status = 200): void
    {
        Http::fake(['openlibrary.org/*' => Http::response($body, $status)]);
    }

    /** GET /isbn/{isbn} as a logged-in user. The ISBN is URL-encoded, so spaces travel as %20. */
    private function lookup(string $isbn): TestResponse
    {
        return $this->withToken($this->token)->getJson('/api/isbn/'.rawurlencode($isbn));
    }

    /**
     * The bibkeys parameter of a call to Open Library, read from the URL itself.
     * It works whether the controller writes the query string by hand or passes it as an array.
     */
    private function bibkeysOf(Request $request): ?string
    {
        parse_str((string) parse_url($request->url(), PHP_URL_QUERY), $query);

        return $query['bibkeys'] ?? null;
    }

    // ------------------------------------------------------------------
    // Access
    // ------------------------------------------------------------------

    /** Without a token, 401 (only logged-in users add books). */
    public function test_lookup_requires_a_token(): void
    {
        Http::fake();

        $this->getJson('/api/isbn/9788420412146')->assertUnauthorized();

        Http::assertNothingSent();
    }

    // ------------------------------------------------------------------
    // Validation (our side: 422, and Open Library is never called)
    // ------------------------------------------------------------------

    /** @return array<string, array{string}> */
    public static function malformedIsbns(): array
    {
        return [
            'too short' => ['842041214'],
            'letters' => ['97884204121AB'],
            'wrong check digit' => ['9788420412147'],
            'wrong check digit, with hyphens' => ['978-84-204-1214-7'],
            'dots are not stripped' => ['978.84.204.1214.6'],
        ];
    }

    /** A malformed ISBN or a wrong check digit is 422 with the error on "isbn", and Open Library is not called. */
    #[DataProvider('malformedIsbns')]
    public function test_invalid_isbn_returns_422_without_calling_open_library(string $isbn): void
    {
        Http::fake();

        $this->lookup($isbn)
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['isbn']);

        // Rejected before the controller: Open Library is never asked about a malformed ISBN
        Http::assertNothingSent();
    }

    /** @return array<string, array{string}> */
    public static function validIsbns(): array
    {
        return [
            'ISBN-13' => ['9788420412146'],
            'ISBN-10' => ['8420412147'],
            'ISBN-10 ending in X' => ['080442957X'],
        ];
    }

    /** Both ISBN-10 and ISBN-13 are accepted (200). */
    #[DataProvider('validIsbns')]
    public function test_isbn_10_and_isbn_13_are_accepted(string $isbn): void
    {
        $this->fakeOpenLibrary($this->openLibraryBook($isbn));

        $this->lookup($isbn)
            ->assertOk()
            ->assertJsonPath('found', true)
            ->assertJsonPath('isbn', $isbn);
    }

    /** @return array<string, array{string, string}> */
    public static function isbnsWithSeparators(): array
    {
        return [
            'hyphens' => ['978-84-204-1214-6', '9788420412146'],
            'spaces' => ['978 84 204 1214 6', '9788420412146'],
            'ISBN-10, hyphens and lowercase x' => ['0-8044-2957-x', '080442957X'],
        ];
    }

    /**
     * Hyphens and spaces are removed (and x becomes X) BEFORE validating. From then on only the clean ISBN is used:
     * in the answer, in the call to Open Library and in the cache key.
     */
    #[DataProvider('isbnsWithSeparators')]
    public function test_hyphens_and_spaces_are_removed(string $isbn, string $cleanIsbn): void
    {
        $this->fakeOpenLibrary($this->openLibraryBook($cleanIsbn));

        // found: true also proves it: the fake only has the book under the clean ISBN
        $this->lookup($isbn)
            ->assertOk()
            ->assertJsonPath('found', true)
            ->assertJsonPath('isbn', $cleanIsbn);

        Http::assertSent(fn (Request $request) => $this->bibkeysOf($request) === "ISBN:$cleanIsbn");
    }

    // ------------------------------------------------------------------
    // Found
    // ------------------------------------------------------------------

    /** A known ISBN returns found: true and the book's data, with the contract's keys (cover_url, not cover_image_url). */
    public function test_known_isbn_returns_the_book_data(): void
    {
        $this->fakeOpenLibrary($this->openLibraryBook());

        // Exact: every key of the contract and nothing else (no cover_image_url, no Open Library leftovers)
        $this->lookup('9788420412146')
            ->assertOk()
            ->assertExactJson([
                'found' => true,
                'isbn' => '9788420412146',
                'title' => 'Don Quijote de la Mancha',
                'author' => 'Miguel de Cervantes Saavedra',
                'publisher' => 'Real Academia Española / Alfaguara',
                'publication_year' => 2015,
                'page_count' => 1249,
                'cover_url' => 'https://covers.openlibrary.org/b/id/12345-L.jpg',
            ]);
    }

    /** Several authors come as one string, separated by ", ". */
    public function test_several_authors_are_joined(): void
    {
        $this->fakeOpenLibrary($this->openLibraryBook(changes: [
            'authors' => [['name' => 'Terry Pratchett'], ['name' => 'Neil Gaiman']],
        ]));

        $this->lookup('9788420412146')->assertJsonPath('author', 'Terry Pratchett, Neil Gaiman');
    }

    /** @return array<string, array{string, int|null}> */
    public static function publishDates(): array
    {
        return [
            'year only' => ['2015', 2015],
            'month and year' => ['May 1967', 1967],
            'full date' => ['1967-05-30', 1967],
            'no year in it' => ['unknown', null],
        ];
    }

    /** publication_year is the 4-digit year found in Open Library's free-text publish_date (or null). */
    #[DataProvider('publishDates')]
    public function test_publication_year_comes_from_publish_date(string $publishDate, ?int $expectedYear): void
    {
        $this->fakeOpenLibrary($this->openLibraryBook(changes: ['publish_date' => $publishDate]));

        $this->lookup('9788420412146')->assertJsonPath('publication_year', $expectedYear);
    }

    /** Without a cover on Open Library, cover_url is null (never a URL that gives 404). */
    public function test_cover_url_is_null_without_a_cover(): void
    {
        $book = $this->openLibraryBook();
        unset($book['ISBN:9788420412146']['cover']);
        $this->fakeOpenLibrary($book);

        $this->lookup('9788420412146')
            ->assertOk()
            ->assertJsonPath('found', true)
            ->assertJsonPath('cover_url', null);
    }

    /** A book Open Library only knows the title of: the other fields are null, not missing and not an error. */
    public function test_missing_fields_are_null(): void
    {
        $this->fakeOpenLibrary(['ISBN:9788420412146' => ['title' => 'Don Quijote de la Mancha']]);

        $this->lookup('9788420412146')
            ->assertOk()
            ->assertExactJson([
                'found' => true,
                'isbn' => '9788420412146',
                'title' => 'Don Quijote de la Mancha',
                'author' => null,
                'publisher' => null,
                'publication_year' => null,
                'page_count' => null,
                'cover_url' => null,
            ]);
    }

    // ------------------------------------------------------------------
    // Not found and failures: always 200 with found: false, never 500
    // ------------------------------------------------------------------

    /** An ISBN Open Library doesn't know (it answers {}) is 200 with found: false. */
    public function test_unknown_isbn_returns_found_false(): void
    {
        // This is literally what Open Library answers for an ISBN it doesn't have
        $this->fakeOpenLibrary('{}');

        $this->lookup('9788420412146')
            ->assertOk()
            ->assertJsonPath('found', false);
    }

    /** If Open Library answers with an error (500), it is 200 with found: false. */
    public function test_open_library_error_returns_found_false(): void
    {
        $this->fakeOpenLibrary('', 500);

        $this->lookup('9788420412146')
            ->assertOk()
            ->assertJsonPath('found', false);
    }

    /** If Open Library doesn't answer (timeout, no network), it is 200 with found: false. */
    public function test_open_library_down_returns_found_false(): void
    {
        Http::fake(['openlibrary.org/*' => Http::failedConnection()]);

        $this->lookup('9788420412146')
            ->assertOk()
            ->assertJsonPath('found', false);
    }

    // ------------------------------------------------------------------
    // Cache
    // ------------------------------------------------------------------

    /** The second lookup of the same ISBN doesn't call Open Library again. */
    public function test_second_lookup_uses_the_cache(): void
    {
        $this->fakeOpenLibrary($this->openLibraryBook());

        $this->lookup('9788420412146')->assertJsonPath('found', true);
        $this->lookup('9788420412146')->assertJsonPath('found', true);

        Http::assertSentCount(1);
    }

    /** The same book with and without hyphens is ONE cache entry (the key uses the clean ISBN). */
    public function test_hyphenated_and_clean_isbn_share_the_cache(): void
    {
        $this->fakeOpenLibrary($this->openLibraryBook());

        $this->lookup('978-84-204-1214-6')->assertJsonPath('found', true);
        $this->lookup('9788420412146')->assertJsonPath('found', true);

        Http::assertSentCount(1);
    }

    /** A failed lookup (Open Library down) is NOT cached: when it comes back, the next lookup finds the book. */
    public function test_a_failed_lookup_is_not_cached(): void
    {
        Http::fakeSequence('openlibrary.org/*')
            ->pushFailedConnection()
            ->push($this->openLibraryBook());

        $this->lookup('9788420412146')->assertJsonPath('found', false);
        $this->lookup('9788420412146')->assertJsonPath('found', true);

        // Two calls: the failure was not stored, so the second lookup asked Open Library again
        Http::assertSentCount(2);
    }
}
