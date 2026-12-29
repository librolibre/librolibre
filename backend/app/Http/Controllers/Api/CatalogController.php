<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\AutocompleteRequest;
use App\Http\Requests\CatalogFilterRequest;
use App\Http\Resources\BookSuggestionResource;
use App\Http\Resources\CatalogBookResource;
use App\Http\Resources\MapMarkerResource;
use App\Models\Book;
use App\Models\Offer;
use App\Models\User;
use App\Rules\Isbn;
use Dedoc\Scramble\Attributes\Group;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;

/**
 * The catalogue, as a list, as a map, as the search box's suggestions and as the most requested titles. All of them find the same books (filteredBooks).
 */
#[Group('Catalog')]
class CatalogController extends Controller
{
    /** Book condition codes, best first: min_condition takes that one and the ones before it. */
    public const CONDITIONS_BEST_FIRST = ['new', 'like_new', 'very_good', 'good', 'acceptable'];

    /** Enough for a city, and the map stays fast. */
    private const MAX_MARKERS = 200;

    /** The lines of the search box's drop-down. */
    private const MAX_SUGGESTIONS = 6;

    /** The book page shows 6 and leaves out its own title. */
    private const MAX_POPULAR = 7;

    // Vocales con tilde y su versión sin tilde, para buscar sin distinguir tildes (la ñ no cambia) - Laurence
    private const ACCENTED = 'áàäâéèëêíìïîóòöôúùüûÁÀÄÂÉÈËÊÍÌÏÎÓÒÖÔÚÙÜÛ';

    private const UNACCENTED = 'aaaaeeeeiiiioooouuuuAAAAEEEEIIIIOOOOUUUU';

    /**
     * Buscar en el catálogo
     *
     * RF-13 a RF-19. No incluye los libros propios ni de los otros usuarios bloqueados (en ambos sentidos)
     * ni de usuarios suspendidos, ni tampoco los pausados, ocultos, retirados o entregados. Los ofrecidos en
     * otro trueque (`locked`) sí aparecen y se pueden pedir (RN-07). Los reservados se incluyen con
     * `status: reserved`. La búsqueda `q` es por título, autor o ISBN (con o sin guiones), sin distinguir
     * mayúsculas ni tildes. Orden por defecto: `newest`. Un visitante (sin token) recibe los resultados sin `distance_km` (RF-02).
     * Debe responder en menos de 3 segundos.
     */
    public function index(CatalogFilterRequest $request): AnonymousResourceCollection
    {
        $viewer = $request->user();
        $sort = $request->validated('sort') ?? 'newest';

        // Sin ubicación, ordenar por distancia es ordenar por fecha (CU-04, 1a) - Laurence
        if ($sort === 'distance' && ! $this->hasLocation($viewer)) {
            $sort = 'newest';
        }

        $books = $this->filteredBooks($request)
            ->when($sort === 'distance', fn (Builder $query) => $query->orderByRaw('distance_km asc nulls last'))
            ->when($sort === 'title', fn (Builder $query) => $query->orderBy('books.title'))
            ->when($sort === 'newest', fn (Builder $query) => $query->orderByDesc('books.created_at'))
            ->orderByDesc('books.id')
            ->withCardRelations($viewer)
            ->paginate(20)
            ->withQueryString();

        return CatalogBookResource::collection($books);
    }

    /**
     * Sugerir libros mientras se escribe
     *
     * Para el desplegable del buscador: los 6 títulos que mejor encajan con `q`, entre los mismos libros que
     * encontraría `/catalog` con esa búsqueda (y con los demás filtros, si se envían). Primero los títulos que empiezan
     * así, luego los que tienen una palabra que empieza así, después los autores y al final los que solo lo contienen.
     * Los ejemplares del mismo libro salen en una sola línea. `meta.total` son todos los libros encontrados, para
     * «Ver todos los resultados». Disponible para visitantes, igual que el catálogo.
     */
    public function autocomplete(AutocompleteRequest $request): AnonymousResourceCollection
    {
        $q = addcslashes($this->withoutAccents($request->validated('q')), '%_\\');
        $title = $this->unaccentedSql('min(books.title)');
        $author = $this->unaccentedSql('min(books.author)');

        // One query: the window function counts every match before the limit keeps the best ones
        $suggestions = $this->filteredBooks($request)
            ->select([])
            ->selectRaw('min(books.title) as title, min(books.author) as author, min(books.cover_url) as cover_url')
            ->selectRaw('count(*) as copies, min(books.id) as first_id, sum(count(*)) over () as total')
            ->groupByRaw("lower({$this->unaccentedSql('books.title')}), lower({$this->unaccentedSql('books.author')})")
            ->orderByRaw(
                "case when {$title} ilike ? then 0 when {$title} ilike ? then 1 when {$author} ilike ? or {$author} ilike ? then 2 when {$title} ilike ? then 3 else 4 end",
                ["{$q}%", "% {$q}%", "{$q}%", "% {$q}%", "%{$q}%"],
            )
            ->orderByRaw('min(books.title), min(books.id)')
            ->limit(self::MAX_SUGGESTIONS)
            ->get();

        return BookSuggestionResource::collection($suggestions)
            ->additional(['meta' => ['total' => (int) ($suggestions->first()?->getAttribute('total') ?? 0)]]);
    }

    /**
     * Obtener los libros más populares
     *
     * Los 7 títulos que más personas distintas han pedido, contando todas las solicitudes de cualquier ejemplar. Solo
     * salen los que alguien tiene ahora en el catálogo y se pueden pedir (los reservados no). Los ejemplares del mismo
     * libro salen en una sola línea, como en `/catalog/autocomplete`. Acepta los filtros de `/catalog`. Disponible para
     * visitantes.
     */
    public function popular(CatalogFilterRequest $request): AnonymousResourceCollection
    {
        $titleKey = fn (string $table): string => "lower({$this->unaccentedSql("{$table}.title")})";
        $authorKey = fn (string $table): string => "lower({$this->unaccentedSql("{$table}.author")})";

        // Requests for copies already delivered count too: the title is still in demand
        $requests = Offer::query()
            ->join('books as requested', 'requested.id', '=', 'offers.book_requested_id')
            ->selectRaw("{$titleKey('requested')} as title_key, {$authorKey('requested')} as author_key")
            ->selectRaw('count(distinct offers.requester_id) as people')
            ->groupBy('title_key', 'author_key');

        $books = $this->filteredBooks($request)
            ->select([])
            ->selectRaw('min(books.title) as title, min(books.author) as author, min(books.cover_url) as cover_url')
            ->selectRaw('count(*) as copies, min(books.id) as first_id')
            ->joinSub($requests, 'requests', fn (JoinClause $join) => $join
                ->on('requests.title_key', '=', DB::raw($titleKey('books')))
                ->on('requests.author_key', '=', DB::raw($authorKey('books'))))
            ->where('books.status', '!=', 'reserved')
            ->groupBy('requests.title_key', 'requests.author_key', 'requests.people')
            ->orderByDesc('requests.people')
            ->orderByRaw('min(books.title), min(books.id)')
            ->limit(self::MAX_POPULAR)
            ->get();

        return BookSuggestionResource::collection($books);
    }

    /** The SQL that removes a column's accents, as withoutAccents() does with the text. Only for our own columns. */
    private function unaccentedSql(string $column): string
    {
        return sprintf("translate(%s, '%s', '%s')", $column, self::ACCENTED, self::UNACCENTED);
    }

    /**
     * The text with the accented vowels replaced, the same way translate() does it in the query.
     */
    private function withoutAccents(string $text): string
    {
        return strtr($text, array_combine(mb_str_split(self::ACCENTED), str_split(self::UNACCENTED)));
    }

    /**
     * Obtener los marcadores del mapa
     *
     * RF-17, HU-12. Los mismos filtros y los mismos libros que `/catalog`, sin paginar (`page` y `sort` no se usan).
     * Solo los de propietarios con ubicación, y como máximo 200: los más cercanos, o los más recientes si no tengo
     * ubicación. Las coordenadas son las aproximadas del propietario (≈ 1 km), así que varios libros pueden
     * compartir punto. Disponible para visitantes, igual que el catálogo (CU-04).
     */
    public function map(CatalogFilterRequest $request): AnonymousResourceCollection
    {
        $books = $this->filteredBooks($request)
            ->addSelect(['owners.latitude as owner_latitude', 'owners.longitude as owner_longitude'])
            ->whereNotNull('owners.latitude')
            ->whereNotNull('owners.longitude')
            ->when($this->hasLocation($request->user()), fn (Builder $query) => $query->orderByRaw('distance_km asc'))
            ->orderByDesc('books.created_at')
            ->orderByDesc('books.id')
            ->with('photos')
            ->limit(self::MAX_MARKERS)
            ->get();

        return MapMarkerResource::collection($books);
    }

    /**
     * The books a catalogue search finds, for the list and the map: visible, from active owners, without my own or
     * those of anyone in a block with me, and with the request's filters. With distance_km when someone is logged in.
     *
     * @return Builder<Book>
     */
    private function filteredBooks(CatalogFilterRequest $request): Builder
    {
        $filters = $request->validated();
        $viewer = $request->user();
        $hasLocation = $this->hasLocation($viewer);

        // Sin ubicación no hay desde dónde medir (un visitante tampoco tiene): max_distance se ignora,
        // en vez de dar error (CU-04, 1a) - Laurence
        if (! $hasLocation) {
            unset($filters['max_distance']);
        }

        // Haversine distance in km between the viewer and the owner (the same formula as User::distanceTo); null if the owner has no location.
        // least: rounding can push the value under the root just past 1 and asin would fail.
        // The case is needed because PostgreSQL's least skips nulls: without it a missing location gives 1 (20015 km).
        $distanceSql = '(case when owners.latitude is null or owners.longitude is null then null'
            .' else 2 * 6371 * asin(sqrt(least(1,'
            .' power(sin((radians(owners.latitude) - radians(?)) / 2), 2)'
            .' + cos(radians(?)) * cos(radians(owners.latitude)) * power(sin((radians(owners.longitude) - radians(?)) / 2), 2)'
            .'))) end)';
        $distanceBindings = $hasLocation ? [$viewer->latitude, $viewer->latitude, $viewer->longitude] : [];

        return Book::query()
            ->select('books.*')
            ->join('users as owners', 'owners.id', '=', 'books.user_id')
            ->whereIn('books.status', ['available', 'locked', 'reserved'])
            ->where('owners.status', 'active')
            ->when($viewer, fn (Builder $query) => $query
                ->where('books.user_id', '!=', $viewer->id)
                ->whereNotExists(fn ($block) => $block
                    ->selectRaw('1')
                    ->from('blocks')
                    ->where(fn ($w) => $w
                        ->where('blocks.user_blocker_id', $viewer->id)
                        ->whereColumn('blocks.user_blocked_id', 'books.user_id'))
                    ->orWhere(fn ($w) => $w
                        ->whereColumn('blocks.user_blocker_id', 'books.user_id')
                        ->where('blocks.user_blocked_id', $viewer->id))))
            ->when($viewer, fn (Builder $query) => $hasLocation
                ? $query->selectRaw("{$distanceSql} as distance_km", $distanceBindings)
                : $query->selectRaw('null as distance_km'))
            // Título y autor sin tildes, y el ISBN limpio como en GET /isbn/{isbn} - Laurence
            ->when($filters['q'] ?? null, function (Builder $query, string $q) {
                $like = '%'.addcslashes($this->withoutAccents($q), '%_\\').'%';
                $translate = 'translate(%s, ?, ?) ilike ?';
                $bindings = [self::ACCENTED, self::UNACCENTED, $like];
                $query->where(fn ($w) => $w
                    ->whereRaw(sprintf($translate, 'books.title'), $bindings)
                    ->orWhereRaw(sprintf($translate, 'books.author'), $bindings)
                    ->orWhere('books.isbn', Isbn::normalize($q)));
            })
            ->when($filters['category'] ?? null, fn (Builder $query, array $codes) => $query
                ->whereHas('categories', fn ($c) => $c->whereIn('code', $codes)))
            ->when($filters['language'] ?? null, fn (Builder $query, array $codes) => $query
                ->whereHas('language', fn ($l) => $l->whereIn('code', $codes)))
            ->when($filters['min_condition'] ?? null, fn (Builder $query, string $code) => $query
                ->whereHas('condition', fn ($c) => $c->whereIn('code', array_slice(
                    self::CONDITIONS_BEST_FIRST,
                    0,
                    array_search($code, self::CONDITIONS_BEST_FIRST) + 1,
                ))))
            ->when($filters['exclude_defects'] ?? null, fn (Builder $query, array $codes) => $query
                ->whereDoesntHave('defects', fn ($d) => $d->whereIn('code', $codes)))
            ->when($filters['binding_type'] ?? null, fn (Builder $query, array $codes) => $query
                ->whereHas('bindingType', fn ($b) => $b->whereIn('code', $codes)))
            ->when($request->has('has_defects'), fn (Builder $query) => $request->boolean('has_defects')
                ? $query->whereHas('defects')
                : $query->whereDoesntHave('defects'))
            // false does not filter: every book can be swapped, donation books too
            ->when($request->boolean('is_donation'), fn (Builder $query) => $query->where('books.is_donation', true))
            ->when(isset($filters['year_min']), fn (Builder $query) => $query->where('books.publication_year', '>=', $filters['year_min']))
            ->when(isset($filters['year_max']), fn (Builder $query) => $query->where('books.publication_year', '<=', $filters['year_max']))
            ->when(isset($filters['max_distance']), fn (Builder $query) => $query
                ->whereRaw("{$distanceSql} <= ?", [...$distanceBindings, $filters['max_distance']]));
    }

    private function hasLocation(?User $viewer): bool
    {
        return $viewer?->latitude !== null && $viewer?->longitude !== null;
    }
}
