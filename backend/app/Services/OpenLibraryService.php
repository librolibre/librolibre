<?php

namespace App\Services;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/**
 * Looks up a book by ISBN in Open Library's books API (#39), for GET /isbn/{isbn}.
 * Laravel injects it into IsbnController by type-hint (no constructor needed).
 * Settings (URL, timeout, user agent) live in config/services.php under "openlibrary".
 */
class OpenLibraryService
{
    /** A book's data hardly ever changes, so a found book stays cached for a month */
    private const CACHE_DAYS = 30;

    /**
     * The book's data in the contract's shape (IsbnLookup in docs/api/openapi.yaml).
     * Never throws: unknown ISBN, Open Library error or no network all give found: false.
     *
     * @param  string  $isbn  Already clean: no hyphens or spaces, X in uppercase (IsbnLookupRequest does it)
     * @return array<string, mixed>
     */
    public function lookup(string $isbn): array
    {
        // The clean ISBN in the key: "978-84-…" and "97884…" are the same cache entry
        $cacheKey = "openlibrary:isbn:$isbn";

        $cached = Cache::get($cacheKey);
        if ($cached !== null) {
            return $cached;
        }

        $result = $this->fetch($isbn);

        // Only found books are cached. Not Cache::remember: it would also store a failure (Open Library down),
        // and that ISBN would say found: false for a month even after Open Library comes back
        if ($result['found']) {
            Cache::put($cacheKey, $result, now()->addDays(self::CACHE_DAYS));
        }

        return $result;
    }

    /**
     * One call to Open Library, mapped to the contract's shape.
     *
     * @return array<string, mixed>
     */
    private function fetch(string $isbn): array
    {
        try {
            $response = Http::withUserAgent(config('services.openlibrary.user_agent'))
                ->timeout(config('services.openlibrary.timeout'))
                ->get(config('services.openlibrary.url').'/api/books', [
                    'bibkeys' => "ISBN:$isbn",
                    'format' => 'json',
                    'jscmd' => 'data',
                ]);
        } catch (ConnectionException) {
            // Timeout or no network: Http throws instead of returning a response. Only this is caught,
            // so a bug in our own code still shows up as an error instead of a silent found: false
            return ['found' => false, 'isbn' => $isbn];
        }

        // Open Library answers {"ISBN:…": {…}}, or {} when it doesn't know the ISBN.
        // A 500 or a non-JSON body also gives null here, so it is "not found" too
        $book = $response->json("ISBN:$isbn");

        if (! is_array($book)) {
            return ['found' => false, 'isbn' => $isbn];
        }

        // Every key of the contract, always present: null when Open Library doesn't have that field
        return [
            'found' => true,
            'isbn' => $isbn,
            'title' => $book['title'] ?? null,
            // authors is a list of {name: …}: several authors become "A, B". No authors → null, not ""
            'author' => collect($book['authors'] ?? [])->pluck('name')->filter()->join(', ') ?: null,
            'publisher' => data_get($book, 'publishers.0.name'),
            'publication_year' => $this->yearFrom($book['publish_date'] ?? null),
            'page_count' => $book['number_of_pages'] ?? null,
            // Only when Open Library has a cover: never build a URL that would give 404
            'cover_url' => data_get($book, 'cover.large'),
        ];
    }

    /**
     * publish_date is free text ("2015", "May 1967", "1967-05-30"…): the first 4-digit number is the year.
     */
    private function yearFrom(?string $publishDate): ?int
    {
        if ($publishDate === null || ! preg_match('/\d{4}/', $publishDate, $match)) {
            return null;
        }

        return (int) $match[0];
    }
}
