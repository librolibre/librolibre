<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\CatalogBookResource;
// Ya no se usa aquí: el with() del propietario está en Book::withCardRelations - Laurence
// use App\Models\Block;
use App\Models\Book;
use App\Rules\Isbn;
use Dedoc\Scramble\Attributes\Group;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;

// Ya no se usa: sin ubicación la búsqueda no da error (CU-04, 1a) - Laurence
// use Illuminate\Validation\ValidationException;

/**
 * The catalog. index is implemented; map is still a STUB with fixed data.
 */
#[Group('Catalog')]
class CatalogController extends Controller
{
    /** Book condition codes, best first: min_condition takes that one and the ones before it. */
    private const CONDITIONS_BEST_FIRST = ['new', 'like_new', 'very_good', 'good', 'acceptable'];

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
    public function index(Request $request): AnonymousResourceCollection
    {
        $filters = $request->validate([
            // /** Título o autor. */
            /** Título, autor o ISBN. */
            'q' => ['sometimes', 'string', 'max:255'],
            // /** Código de la categoría. */
            // 'category' => ['sometimes', 'string'],
            // /** Código ISO 639-1. */
            // 'language' => ['sometimes', 'string'],
            // Un código que no existe da 422, como los demás filtros, en vez de una lista vacía (#150) - Laurence
            /** Código de la categoría (los de `GET /categories`). */
            'category' => ['sometimes', 'string', Rule::exists('categories', 'code')],
            /** Código ISO 639-1 (los de `GET /languages`). */
            'language' => ['sometimes', 'string', Rule::exists('languages', 'code')],
            /** Estado mínimo; devuelve ese estado o mejores. */
            'min_condition' => ['sometimes', Rule::in(self::CONDITIONS_BEST_FIRST)],
            /** Excluye los libros con los defectos especificados(e.g., «sin subrayados»). */
            'exclude_defects' => ['sometimes', 'array'],
            'exclude_defects.*' => ['in:underlining,margin_notes,doodles,name_or_dedication,damaged_cover,damaged_spine,folded_pages,loose_pages,water_damage,yellowed_pages,odor,child_use,missing_material,library_stamp'],
            'binding_type' => ['sometimes', 'in:paperback,hardcover,pocket,other'],
            /** `true`: solo libros que se pueden pedir en donación. */
            'is_donation' => ['sometimes', 'boolean'],
            'year_min' => ['sometimes', 'integer'],
            'year_max' => ['sometimes', 'integer'],
            /** `1`: solo libros con algún defecto; `0`: solo libros sin defectos. Sin el parámetro no se filtra. */
            'has_defects' => ['sometimes', 'boolean'],
            // /** En km. Requiere ubicación en el perfil. */
            /** En km. Sin ubicación en el perfil se ignora. */
            'max_distance' => ['sometimes', 'numeric', 'gt:0'],
            // /** Por defecto `newest`. `distance` requiere ubicación en el perfil. */
            /** Por defecto `newest`. Sin ubicación en el perfil, `distance` ordena por `newest`. */
            'sort' => ['sometimes', 'in:distance,newest,title'],
            'page' => ['sometimes', 'integer', 'min:1'],
        ]);

        $viewer = $request->user();
        $sort = $filters['sort'] ?? 'newest';
        $hasLocation = $viewer?->latitude !== null && $viewer?->longitude !== null;

        // // Without a location there is nothing to measure from (a visitor has none either)
        // if (! $hasLocation) {
        //     $message = 'Necesitas una ubicación en tu perfil para buscar por distancia.';
        //     if (isset($filters['max_distance'])) {
        //         throw ValidationException::withMessages(['max_distance' => $message]);
        //     }
        //     if ($sort === 'distance') {
        //         throw ValidationException::withMessages(['sort' => $message]);
        //     }
        // }

        // Sin ubicación no hay desde dónde medir (un visitante tampoco tiene): se ordena por fecha
        // y max_distance se ignora, en vez de dar error (CU-04, 1a) - Laurence
        if (!$hasLocation) {
            $sort = $sort === 'distance' ? 'newest' : $sort;
            unset($filters['max_distance']);
        }

        // Haversine in km between the viewer and the owner; null if the owner has no location.
        // least/greatest: rounding can push the cosine just past 1 and acos would fail.
        // The case is needed because PostgreSQL's least/greatest skip nulls: without it a missing location gives -1 (20015 km).
        $distanceSql = '(case when owners.latitude is null or owners.longitude is null then null'
            . ' else 6371 * acos(least(1, greatest(-1,'
            . ' cos(radians(?)) * cos(radians(owners.latitude)) * cos(radians(owners.longitude) - radians(?))'
            . ' + sin(radians(?)) * sin(radians(owners.latitude))))) end)';
        $distanceBindings = $hasLocation ? [$viewer->latitude, $viewer->longitude, $viewer->latitude] : [];

        $books = Book::query()
            ->select('books.*')
            ->join('users as owners', 'owners.id', '=', 'books.user_id')
            // Reserved books are listed too, with status: reserved
            // ->whereIn('books.status', ['available', 'reserved'])
            // Los libros ofrecidos sí se pueden solicitar (RN-07) - Laurence
            ->whereIn('books.status', ['available', 'locked', 'reserved'])
            // Suspended owners' books are not shown
            ->where('owners.status', 'active')
            ->when($viewer, fn(Builder $query) => $query
                ->where('books.user_id', '!=', $viewer->id)
                // Blocks hide books both ways
                ->whereNotExists(fn($block) => $block
                    ->selectRaw('1')
                    ->from('blocks')
                    ->where(fn($w) => $w
                        ->where('blocks.user_blocker_id', $viewer->id)
                        ->whereColumn('blocks.user_blocked_id', 'books.user_id'))
                    ->orWhere(fn($w) => $w
                        ->whereColumn('blocks.user_blocker_id', 'books.user_id')
                        ->where('blocks.user_blocked_id', $viewer->id))))
            // distance_km only for a logged-in user (RF-02); null if they have no location
            ->when($viewer, fn(Builder $query) => $hasLocation
                ? $query->selectRaw("{$distanceSql} as distance_km", $distanceBindings)
                : $query->selectRaw('null as distance_km'))
            // ->when($filters['q'] ?? null, function (Builder $query, string $q) {
            //     $like = '%'.addcslashes($q, '%_\\').'%';
            //     $query->where(fn ($w) => $w
            //         ->where('books.title', 'ilike', $like)
            //         ->orWhere('books.author', 'ilike', $like));
            // })
            // Título y autor sin tildes, y el ISBN limpio como en GET /isbn/{isbn} - Laurence
            ->when($filters['q'] ?? null, function (Builder $query, string $q) {
                $like = '%' . addcslashes($this->withoutAccents($q), '%_\\') . '%';
                $translate = 'translate(%s, ?, ?) ilike ?';
                $bindings = [self::ACCENTED, self::UNACCENTED, $like];
                $query->where(fn($w) => $w
                    ->whereRaw(sprintf($translate, 'books.title'), $bindings)
                    ->orWhereRaw(sprintf($translate, 'books.author'), $bindings)
                    ->orWhere('books.isbn', Isbn::normalize($q)));
            })
            ->when($filters['category'] ?? null, fn(Builder $query, string $code) => $query
                ->whereHas('categories', fn($c) => $c->where('code', $code)))
            ->when($filters['language'] ?? null, fn(Builder $query, string $code) => $query
                ->whereHas('language', fn($l) => $l->where('code', $code)))
            ->when($filters['min_condition'] ?? null, fn(Builder $query, string $code) => $query
                ->whereHas('condition', fn($c) => $c->whereIn('code', array_slice(
                    self::CONDITIONS_BEST_FIRST,
                    0,
                    array_search($code, self::CONDITIONS_BEST_FIRST) + 1,
                ))))
            ->when($filters['exclude_defects'] ?? null, fn (Builder $query, array $codes) => $query
                ->whereDoesntHave('defects', fn ($d) => $d->whereIn('code', $codes)))
            ->when($filters['binding_type'] ?? null, fn (Builder $query, string $code) => $query
                ->whereHas('bindingType', fn ($b) => $b->where('code', $code)))
            // has_defects: 1 = con algún defecto, 0 = sin ninguno (exclude_defects con todos los códigos hacía lo mismo, con 14 parámetros) - Laurence
            ->when($request->has('has_defects'), fn (Builder $query) => $request->boolean('has_defects')
                ? $query->whereHas('defects')
                : $query->whereDoesntHave('defects'))
            // false does not filter: every book can be swapped, donation books too
            ->when($request->boolean('is_donation'), fn(Builder $query) => $query->where('books.is_donation', true))
            ->when(isset($filters['year_min']), fn(Builder $query) => $query->where('books.publication_year', '>=', $filters['year_min']))
            ->when(isset($filters['year_max']), fn(Builder $query) => $query->where('books.publication_year', '<=', $filters['year_max']))
            // Owners without a location give a null distance and are left out
            ->when(isset($filters['max_distance']), fn(Builder $query) => $query
                ->whereRaw("{$distanceSql} <= ?", [...$distanceBindings, $filters['max_distance']]))
            ->when($sort === 'distance', fn(Builder $query) => $query->orderByRaw('distance_km asc nulls last'))
            ->when($sort === 'title', fn(Builder $query) => $query->orderBy('books.title'))
            ->when($sort === 'newest', fn(Builder $query) => $query->orderByDesc('books.created_at'))
            // Stable order between pages when the sort column ties
            ->orderByDesc('books.id')
            // ->with([
            //     'categories',
            //     'defects',
            //     'language',
            //     'bindingType',
            //     'condition',
            //     'photos',
            //     // The owner's counts in the same query, not several per owner (PublicUserResource)
            //     'user' => fn ($owner) => $owner
            //         ->with('languages')
            //         // ->withAvg('ratingsReceived', 'score')
            //         // ->withCount('ratingsReceived')
            //         // Solo las valoraciones publicadas (RN-13) - Laurence
            //         ->withAvg('publishedRatingsReceived', 'score')
            //         ->withCount('publishedRatingsReceived')
            //         ->withExchangesCount()
            //         ->when($viewer, fn ($o) => $o->addSelect(['blocked_by_me' => Block::query()
            //             ->selectRaw('count(*) > 0')
            //             ->where('user_blocker_id', $viewer->id)
            //             ->whereColumn('user_blocked_id', 'users.id'),
            //         ])),
            // ])
            // El mismo with() que «Mi biblioteca» y el listado de admin, ahora en Book::withCardRelations - Laurence
            ->withCardRelations($viewer)
            ->paginate(20)
            ->withQueryString();

        return CatalogBookResource::collection($books);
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
     * RF-17, HU-12. Mismos filtros que `/catalog`, sin paginar, con un máximo de 200 marcadores.
     * Las coordenadas son aproximadas y se muestran con la API de Google Maps.
     * Disponible para visitantes, igual que el catálogo (CU-04).
     */
    public function map(Request $request)
    {
        $request->validate([
            'q' => ['sometimes', 'string'],
            /** Código de la categoría. */
            'category' => ['sometimes', 'string'],
            'is_donation' => ['sometimes', 'boolean'],
            'max_distance' => ['sometimes', 'numeric'],
        ]);

        return response()->json([
            'data' => [
                [
                    'book_id' => 1,
                    'title' => 'Cien años de soledad',
                    'cover_image_url' => 'https://example.com/storage/cover_image_url.jpg',
                    'location' => [
                        'latitude' => 42.85,
                        'longitude' => -2.67,
                    ],
                ],
            ],
        ]);
    }
}
