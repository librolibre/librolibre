<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\CatalogBookResource;
use Dedoc\Scramble\Attributes\Group;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;

/**
 * The user's own books ("Mi biblioteca"). index is implemented (#45).
 */
// /**
//  * STUB: todos los métodos devuelven datos fijos. No hay lógica ni base de datos.
//  * Los parámetros de ruta son escalares (no modelos) a propósito: con route model binding
//  * Laravel iría a la base de datos y devolvería 404.
//  */
#[Group('My books')]
class MyBookController extends Controller
{
    /** Every status except withdrawn: withdrawing is how a book leaves the library. */
    private const LISTED_STATUSES = ['available', 'locked', 'reserved', 'delivered', 'paused', 'hidden'];

    /**
     * Mostrar la biblioteca del usuario
     *
     * RF-12. Mis libros en todos los estados menos `withdrawn` (un libro retirado ya no aparece),
     * del más reciente al más antiguo, 20 por página.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $filters = $request->validate([
            // 'status' => ['sometimes', 'in:available,locked,reserved,delivered,paused,hidden,withdrawn'],
            /** Solo los libros en este estado. `withdrawn` no se acepta (422). */
            'status' => ['sometimes', Rule::in(self::LISTED_STATUSES)],
            'page' => ['sometimes', 'integer', 'min:1'],
        ]);

        // From the relation: only my books, there is no way to list someone else's
        $books = $request->user()->books()
            ->where('status', '!=', 'withdrawn')
            ->when($filters['status'] ?? null, fn (Builder $query, string $status) => $query->where('status', $status))
            ->latest()
            // Stable order between pages when created_at ties
            ->orderByDesc('id')
            // // The same relations as the catalog (CatalogBookResource), so 20 books are a few queries, not one per book
            // ->with([
            //     'categories',
            //     'defects',
            //     'language',
            //     'bindingType',
            //     'condition',
            //     'photos',
            //     // The owner is always me: the counts in the same query (PublicUserResource), not several per book
            //     'user' => fn ($owner) => $owner
            //         ->with('languages')
            //         // ->withAvg('ratingsReceived', 'score')
            //         // ->withCount('ratingsReceived')
            //         // Only published ratings (RN-13)
            //         ->withAvg('publishedRatingsReceived', 'score')
            //         ->withCount('publishedRatingsReceived')
            //         ->withExchangesCount()
            //         // Nobody can block themselves. Last, so withAvg/withCount have already selected users.*
            //         ->selectRaw('false as blocked_by_me'),
            // ])
            // The same relations as the catalogue and the admin list (CatalogBookResource), preloaded
            ->withCardRelations($request->user())
            ->paginate(20)
            ->withQueryString();

        return CatalogBookResource::collection($books);
    }

    // STUB (#45): replaced by index() above
    // public function index(Request $request)
    // {
    //     $request->validate([
    //         'status' => ['sometimes', 'in:available,locked,reserved,delivered,paused,hidden,withdrawn'],
    //         'page' => ['sometimes', 'integer', 'min:1'],
    //     ]);
    //
    //     return response()->json([
    //         'data' => [
    //             [
    //                 'id' => 42,
    //                 'isbn' => '9788420412146',
    //                 'title' => 'Cien años de soledad',
    //                 'author' => 'Gabriel García Márquez',
    //                 'publisher' => 'Alfaguara',
    //                 'publication_year' => 1,
    //                 'publication_place' => 'Madrid',
    //                 'edition_name' => 'Edición conmemorativa',
    //                 'page_count' => 3,
    //                 'dimensions' => '21 x 14 cm',
    //                 'weight' => 1,
    //                 'cover_image_url' => 'https://example.com/storage/cover_image_url.jpg',
    //                 'categories' => [
    //                     [
    //                         'code' => 'novel',
    //                         'name' => 'Novela',
    //                     ],
    //                 ],
    //                 'language' => 'es',
    //                 'binding_type' => 'paperback',
    //                 'condition' => 'new',
    //                 'defects' => ['underlining'],
    //                 'is_donation' => true,
    //                 'notes' => 'Algún subrayado a lápiz en los primeros capítulos.',
    //                 'photos' => [
    //                     [
    //                         'id' => 1,
    //                         'url' => 'https://example.com/storage/url.jpg',
    //                     ],
    //                 ],
    //                 'status' => 'available',
    //                 'distance_km' => 1.2,
    //                 'owner' => [
    //                     'id' => 3,
    //                     'username' => 'Ane',
    //                     'photo_url' => 'https://example.com/storage/photo_url.jpg',
    //                     'description' => 'Lectora de novela y ensayo.',
    //                     'languages' => ['es', 'eu'],
    //                     'average_rating' => 4.6,
    //                     'ratings_count' => 5,
    //                     'exchanges_count' => 7,
    //                     'member_since' => '2026-11-15T10:00:00Z',
    //                     'blocked_by_me' => false,
    //                 ],
    //                 'is_mine' => false,
    //                 'created_at' => '2026-11-15T10:00:00Z',
    //             ],
    //         ],
    //         'links' => [
    //             'first' => 'http://localhost:8000/api/me/books?page=1',
    //             'last' => 'http://localhost:8000/api/me/books?page=5',
    //             'prev' => 'http://localhost:8000/api/me/books?page=1',
    //             'next' => 'http://localhost:8000/api/me/books?page=3',
    //         ],
    //         'meta' => [
    //             'current_page' => 1,
    //             'last_page' => 5,
    //             'per_page' => 20,
    //             'total' => 93,
    //         ],
    //     ]);
    // }
}
