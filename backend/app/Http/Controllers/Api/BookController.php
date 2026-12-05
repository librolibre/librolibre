<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreBookRequest;
use App\Http\Requests\UpdateBookRequest;
use App\Http\Resources\CatalogBookResource;
use App\Models\Book;
use App\Services\BookService;
use Dedoc\Scramble\Attributes\Group;
use Dedoc\Scramble\Attributes\Response;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

// Used by the store() before #45 (now in BookService)
// use App\Models\BindingType;
// use App\Models\BookCondition;
// use App\Models\Category;
// use App\Models\Defect;
// use App\Models\Language;
// use Illuminate\Support\Arr;
// use Illuminate\Support\Facades\DB;

/**
 * The books: show() (#49), store() (#39), update(), destroy(), pause() and resume() (#45).
 * Who can see or change a book is BookPolicy; the status rules are BookService.
 */
// /**
//  * store() (#39), update(), destroy(), pause() and resume() (#45) are real: the owner check is BookPolicy,
//  * the status rules are BookService. show() is still a STUB (#49) with an int parameter on purpose:
//  * with route model binding Laravel would go to the database and answer 404.
//  */
// /**
//  * store() (#39) is real. The rest are still STUBS (#45 and #49):
//  * STUB: todos los métodos devuelven datos fijos. No hay lógica ni base de datos.
//  * Los parámetros de ruta son escalares (no modelos) a propósito: con route model binding
//  * Laravel iría a la base de datos y devolvería 404.
//  */
#[Group('My books')]
class BookController extends Controller
{
    /**
     * Ver la ficha de un libro
     *
     * RF-15. Un libro oculto (`hidden`) o retirado (`withdrawn`) solo lo ve su propietario; también es 404 si el
     * propietario está suspendido o me ha bloqueado. Los demás estados se ven, con su `status` (el front decide si
     * se puede pedir). Con sesión iniciada trae `distance_km` (`null` si alguno de los dos no tiene ubicación).
     */
    #[Group('Catalog')]
    #[Response(status: 404, description: 'El recurso no existe o no es visible para el usuario.', type: 'array{message: string}')]
    public function show(Request $request, Book $book): CatalogBookResource
    {
        // 404 for a missing book (route model binding) and for one I can't see (BookPolicy::view).
        // inspect()->authorize(): the same check and the same 404 as Gate::authorize(), written this way so
        // Scramble doesn't document a 403 that this policy never gives
        Gate::inspect('view', $book)->authorize();

        // loadMissing: BookPolicy::view has already loaded the owner, so only their languages are added
        $book->loadMissing(['categories', 'defects', 'language', 'bindingType', 'condition', 'photos', 'user.languages']);

        // The resource only shows distance_km to a logged-in user
        $viewer = $request->user();
        $book->setAttribute('distance_km', $viewer?->distanceTo($book->user));

        return new CatalogBookResource($book);
    }

    // Stub before #49 (fixed data, no database)
    // public function show(int $book)
    // {
    //     return response()->json([
    //         'data' => [
    //             'id' => 42,
    //             'isbn' => '9788420412146',
    //             'title' => 'Cien años de soledad',
    //             'author' => 'Gabriel García Márquez',
    //             'publisher' => 'Alfaguara',
    //             'publication_year' => 1,
    //             'publication_place' => 'Madrid',
    //             'edition_name' => 'Edición conmemorativa',
    //             'page_count' => 3,
    //             'dimensions' => '21 x 14 cm',
    //             'weight' => 1,
    //             'cover_image_url' => 'https://example.com/storage/cover_image_url.jpg',
    //             'categories' => [
    //                 [
    //                     'code' => 'novel',
    //                     'name' => 'Novela',
    //                 ],
    //             ],
    //             'language' => 'es',
    //             'binding_type' => 'paperback',
    //             'condition' => 'new',
    //             'defects' => ['underlining'],
    //             'is_donation' => true,
    //             'notes' => 'Algún subrayado a lápiz en los primeros capítulos.',
    //             'photos' => [
    //                 [
    //                     'id' => 1,
    //                     'url' => 'https://example.com/storage/url.jpg',
    //                 ],
    //             ],
    //             'status' => 'available',
    //             'distance_km' => 1.2,
    //             'owner' => [
    //                 'id' => 3,
    //                 'username' => 'Ane',
    //                 'photo_url' => 'https://example.com/storage/photo_url.jpg',
    //                 'description' => 'Lectora de novela y ensayo.',
    //                 'languages' => ['es', 'eu'],
    //                 'average_rating' => 4.6,
    //                 'ratings_count' => 5,
    //                 'exchanges_count' => 7,
    //                 'member_since' => '2026-11-15T10:00:00Z',
    //                 'blocked_by_me' => false,
    //             ],
    //             'is_mine' => false,
    //             'created_at' => '2026-11-15T10:00:00Z',
    //         ],
    //     ]);
    // }

    /**
     * Publicar un libro
     *
     * RF-06 a RF-11. Se crea automaticamente en estado `available`.
     */
    #[Response(status: 422, description: 'Error de validación.', type: 'array{message: string, errors: array}')]
    public function store(StoreBookRequest $request, BookService $books)
    {
        // The codes → ids, the transaction and the lists now live in BookService, shared with update()
        $book = $books->create($request->user(), $request->validated());

        /** @status 201 */
        return (new CatalogBookResource($book))->response()->setStatusCode(201);
    }

    // Before #45 (same steps, now in BookService::create)
    // public function store(StoreBookRequest $request)
    // {
    //     $data = $request->validated();
    //
    //     // One transaction: if the categories or defects fail, there is no half-created book left behind
    //     $book = DB::transaction(function () use ($request, $data) {
    //         // Through the relation, so the owner is always the logged-in user. user_id and status are not
    //         // fillable: whatever the request sends, the owner is me and the status is the DB default (available)
    //         $book = $request->user()->books()->create([
    //             ...Arr::only($data, [
    //                 'isbn', 'title', 'author', 'publisher', 'publication_year', 'publication_place',
    //                 'edition_name', 'page_count', 'dimensions', 'weight', 'cover_url', 'notes', 'is_donation',
    //             ]),
    //             // The request sends codes; the table stores ids. StoreBookRequest already checked they exist
    //             'language_id' => Language::where('code', $data['language'])->value('id'),
    //             'binding_type_id' => BindingType::where('code', $data['binding_type'])->value('id'),
    //             'condition_id' => BookCondition::where('code', $data['condition'])->value('id'),
    //         ]);
    //
    //         $book->categories()->sync(Category::whereIn('code', $data['categories'])->pluck('id'));
    //         // Defects are optional: without them the book has none
    //         $book->defects()->sync(Defect::whereIn('code', $data['defects'] ?? [])->pluck('id'));
    //
    //         return $book;
    //     });
    //
    //     // fresh(): reads the row again, so status and created_at come from the database, with the relations
    //     // CatalogBookResource needs (the Book shape of the contract)
    //     $book = $book->fresh(['categories', 'defects', 'language', 'bindingType', 'condition', 'photos', 'user.languages']);
    //
    //     /** @status 201 */
    //     return (new CatalogBookResource($book))->response()->setStatusCode(201);
    // }

    // Stub before #39 (fixed data, no database)
    // public function store(Request $request)
    // {
    //     $request->validate([
    //         /** Vacío si se añade a mano (RF-08). */
    //         'isbn' => ['nullable', 'string'],
    //         'title' => ['required', 'string', 'max:255'],
    //         'author' => ['required', 'string', 'max:255'],
    //         'publisher' => ['nullable', 'string', 'max:255'],
    //         'publication_year' => ['nullable', 'integer'],
    //         'publication_place' => ['nullable', 'string', 'max:255'],
    //         'edition_name' => ['nullable', 'string', 'max:255'],
    //         'page_count' => ['nullable', 'integer', 'min:1'],
    //         'dimensions' => ['nullable', 'string', 'max:50'],
    //         /** En gramos. */
    //         'weight' => ['nullable', 'integer'],
    //         'cover_image_url' => ['nullable', 'string', 'url'],
    //         /** Códigos de las categorías (los de `GET /categories`). */
    //         'categories' => ['required', 'array', 'min:1'],
    //         'categories.*' => ['string', 'distinct'],
    //         'language' => ['required', 'string', 'min:2', 'max:2'],
    //         'binding_type' => ['required', 'in:paperback,hardcover,pocket,other'],
    //         'condition' => ['required', 'in:new,like_new,very_good,good,acceptable'],
    //         'defects' => ['sometimes', 'array'],
    //         'defects.*' => ['distinct', 'in:underlining,margin_notes,doodles,name_or_dedication,damaged_cover,damaged_spine,folded_pages,loose_pages,water_damage,yellowed_pages,odor,child_use,missing_material,library_stamp'],
    //         /** `false` = «Solo trueque»; `true` = «Trueque y donación» (RN-04). */
    //         'is_donation' => ['required', 'boolean'],
    //         'notes' => ['nullable', 'string', 'max:500'],
    //     ]);
    //
    //     /** @status 201 */
    //     return response()->json([
    //         'data' => [
    //             'id' => 42,
    //             'isbn' => '9788420412146',
    //             'title' => 'Cien años de soledad',
    //             'author' => 'Gabriel García Márquez',
    //             'publisher' => 'Alfaguara',
    //             'publication_year' => 1,
    //             'publication_place' => 'Madrid',
    //             'edition_name' => 'Edición conmemorativa',
    //             'page_count' => 3,
    //             'dimensions' => '21 x 14 cm',
    //             'weight' => 1,
    //             'cover_image_url' => 'https://example.com/storage/cover_image_url.jpg',
    //             'categories' => [
    //                 [
    //                     'code' => 'novel',
    //                     'name' => 'Novela',
    //                 ],
    //             ],
    //             'language' => 'es',
    //             'binding_type' => 'paperback',
    //             'condition' => 'new',
    //             'defects' => ['underlining'],
    //             'is_donation' => true,
    //             'notes' => 'Algún subrayado a lápiz en los primeros capítulos.',
    //             'photos' => [
    //                 [
    //                     'id' => 1,
    //                     'url' => 'https://example.com/storage/url.jpg',
    //                 ],
    //             ],
    //             'status' => 'available',
    //             'distance_km' => 1.2,
    //             'owner' => [
    //                 'id' => 3,
    //                 'username' => 'Ane',
    //                 'photo_url' => 'https://example.com/storage/photo_url.jpg',
    //                 'description' => 'Lectora de novela y ensayo.',
    //                 'languages' => ['es', 'eu'],
    //                 'average_rating' => 4.6,
    //                 'ratings_count' => 5,
    //                 'exchanges_count' => 7,
    //                 'member_since' => '2026-11-15T10:00:00Z',
    //                 'blocked_by_me' => false,
    //             ],
    //             'is_mine' => false,
    //             'created_at' => '2026-11-15T10:00:00Z',
    //         ],
    //     ]);
    // }

    /**
     * Editar la ficha de un libro
     *
     * Solo el propietario del libro puede editar su ficha (RF-12). Mismo cuerpo que `POST /books`: PUT sustituye
     * la ficha entera (un campo que no se envía se vacía; las categorías y defectos enviados son las listas nuevas).
     * El estado no cambia. Un libro retirado o entregado no se puede editar (409 `INVALID_STATUS`).
     */
    #[Response(status: 403, description: 'El usuario no tiene permiso para esta acción.', type: 'array{message: string}')]
    #[Response(status: 404, description: 'El recurso no existe o no es visible para el usuario.', type: 'array{message: string}')]
    #[Response(status: 409, description: 'La operación incumple una regla de negocio.', type: 'array{message: string, code: string}')]
    #[Response(status: 422, description: 'Error de validación.', type: 'array{message: string, errors: array}')]
    public function update(UpdateBookRequest $request, Book $book, BookService $books): CatalogBookResource
    {
        // 404 (route model binding) → 403 and 422 (UpdateBookRequest) → 409 (BookService)
        return new CatalogBookResource($books->update($book, $request->validated()));
    }

    // Stub before #45 (fixed data, no database)
    // public function update(Request $request, int $book)
    // {
    //     $request->validate([
    //         /** Vacío si se añade a mano (RF-08). */
    //         'isbn' => ['nullable', 'string'],
    //         'title' => ['required', 'string', 'max:255'],
    //         'author' => ['required', 'string', 'max:255'],
    //         'publisher' => ['nullable', 'string', 'max:255'],
    //         'publication_year' => ['nullable', 'integer'],
    //         'publication_place' => ['nullable', 'string', 'max:255'],
    //         'edition_name' => ['nullable', 'string', 'max:255'],
    //         'page_count' => ['nullable', 'integer', 'min:1'],
    //         'dimensions' => ['nullable', 'string', 'max:50'],
    //         /** En gramos. */
    //         'weight' => ['nullable', 'integer'],
    //         'cover_image_url' => ['nullable', 'string', 'url'],
    //         /** Códigos de las categorías (los de `GET /categories`). */
    //         'categories' => ['required', 'array', 'min:1'],
    //         'categories.*' => ['string', 'distinct'],
    //         'language' => ['required', 'string', 'min:2', 'max:2'],
    //         'binding_type' => ['required', 'in:paperback,hardcover,pocket,other'],
    //         'condition' => ['required', 'in:new,like_new,very_good,good,acceptable'],
    //         'defects' => ['sometimes', 'array'],
    //         'defects.*' => ['distinct', 'in:underlining,margin_notes,doodles,name_or_dedication,damaged_cover,damaged_spine,folded_pages,loose_pages,water_damage,yellowed_pages,odor,child_use,missing_material,library_stamp'],
    //         /** `false` = «Solo trueque»; `true` = «Trueque y donación» (RN-04). */
    //         'is_donation' => ['required', 'boolean'],
    //         'notes' => ['nullable', 'string', 'max:500'],
    //     ]);
    //
    //     return response()->json([
    //         'data' => [
    //             'id' => 42,
    //             'isbn' => '9788420412146',
    //             'title' => 'Cien años de soledad',
    //             'author' => 'Gabriel García Márquez',
    //             'publisher' => 'Alfaguara',
    //             'publication_year' => 1,
    //             'publication_place' => 'Madrid',
    //             'edition_name' => 'Edición conmemorativa',
    //             'page_count' => 3,
    //             'dimensions' => '21 x 14 cm',
    //             'weight' => 1,
    //             'cover_image_url' => 'https://example.com/storage/cover_image_url.jpg',
    //             'categories' => [
    //                 [
    //                     'code' => 'novel',
    //                     'name' => 'Novela',
    //                 ],
    //             ],
    //             'language' => 'es',
    //             'binding_type' => 'paperback',
    //             'condition' => 'new',
    //             'defects' => ['underlining'],
    //             'is_donation' => true,
    //             'notes' => 'Algún subrayado a lápiz en los primeros capítulos.',
    //             'photos' => [
    //                 [
    //                     'id' => 1,
    //                     'url' => 'https://example.com/storage/url.jpg',
    //                 ],
    //             ],
    //             'status' => 'available',
    //             'distance_km' => 1.2,
    //             'owner' => [
    //                 'id' => 3,
    //                 'username' => 'Ane',
    //                 'photo_url' => 'https://example.com/storage/photo_url.jpg',
    //                 'description' => 'Lectora de novela y ensayo.',
    //                 'languages' => ['es', 'eu'],
    //                 'average_rating' => 4.6,
    //                 'ratings_count' => 5,
    //                 'exchanges_count' => 7,
    //                 'member_since' => '2026-11-15T10:00:00Z',
    //                 'blocked_by_me' => false,
    //             ],
    //             'is_mine' => false,
    //             'created_at' => '2026-11-15T10:00:00Z',
    //         ],
    //     ]);
    // }

    /**
     * Retirar un libro
     *
     * Pasa a `withdrawn` (estado final). No se permite retirar el libro de la lista si está reservado en
     * un intercambio aceptado.
     */
    #[Response(status: 403, description: 'El usuario no tiene permiso para esta acción.', type: 'array{message: string}')]
    #[Response(status: 404, description: 'El recurso no existe o no es visible para el usuario.', type: 'array{message: string}')]
    #[Response(status: 409, description: 'La operación incumple una regla de negocio.', type: 'array{message: string, code: string}')]
    public function destroy(Book $book, BookService $books)
    {
        Gate::authorize('update', $book);

        $books->withdraw($book);

        return response()->noContent();
    }

    // Stub before #45
    // public function destroy(int $book)
    // {
    //     return response()->noContent();
    // }

    /**
     * Pausar un libro (es decir parar temporalmente la disponibilidad de un libro)
     *
     * Solo un libro `available`: pasa a `paused` y deja de salir en el catálogo hasta que se reactive.
     */
    #[Response(status: 403, description: 'El usuario no tiene permiso para esta acción.', type: 'array{message: string}')]
    #[Response(status: 404, description: 'El recurso no existe o no es visible para el usuario.', type: 'array{message: string}')]
    #[Response(status: 409, description: 'La operación incumple una regla de negocio.', type: 'array{message: string, code: string}')]
    public function pause(Book $book, BookService $books): CatalogBookResource
    {
        Gate::authorize('update', $book);

        return new CatalogBookResource($books->pause($book));
    }

    // Stub before #45 (fixed data, no database)
    // public function pause(int $book)
    // {
    //     return response()->json([
    //         'data' => [
    //             'id' => 42,
    //             'isbn' => '9788420412146',
    //             'title' => 'Cien años de soledad',
    //             'author' => 'Gabriel García Márquez',
    //             'publisher' => 'Alfaguara',
    //             'publication_year' => 1,
    //             'publication_place' => 'Madrid',
    //             'edition_name' => 'Edición conmemorativa',
    //             'page_count' => 3,
    //             'dimensions' => '21 x 14 cm',
    //             'weight' => 1,
    //             'cover_image_url' => 'https://example.com/storage/cover_image_url.jpg',
    //             'categories' => [
    //                 [
    //                     'code' => 'novel',
    //                     'name' => 'Novela',
    //                 ],
    //             ],
    //             'language' => 'es',
    //             'binding_type' => 'paperback',
    //             'condition' => 'new',
    //             'defects' => ['underlining'],
    //             'is_donation' => true,
    //             'notes' => 'Algún subrayado a lápiz en los primeros capítulos.',
    //             'photos' => [
    //                 [
    //                     'id' => 1,
    //                     'url' => 'https://example.com/storage/url.jpg',
    //                 ],
    //             ],
    //             'status' => 'available',
    //             'distance_km' => 1.2,
    //             'owner' => [
    //                 'id' => 3,
    //                 'username' => 'Ane',
    //                 'photo_url' => 'https://example.com/storage/photo_url.jpg',
    //                 'description' => 'Lectora de novela y ensayo.',
    //                 'languages' => ['es', 'eu'],
    //                 'average_rating' => 4.6,
    //                 'ratings_count' => 5,
    //                 'exchanges_count' => 7,
    //                 'member_since' => '2026-11-15T10:00:00Z',
    //                 'blocked_by_me' => false,
    //             ],
    //             'is_mine' => false,
    //             'created_at' => '2026-11-15T10:00:00Z',
    //         ],
    //     ]);
    // }

    /**
     * Reactivar un libro pausado
     *
     * Solo un libro `paused`: vuelve a `available`. Un libro oculto por un administrador no se reactiva así.
     */
    #[Response(status: 403, description: 'El usuario no tiene permiso para esta acción.', type: 'array{message: string}')]
    #[Response(status: 404, description: 'El recurso no existe o no es visible para el usuario.', type: 'array{message: string}')]
    #[Response(status: 409, description: 'La operación incumple una regla de negocio.', type: 'array{message: string, code: string}')]
    public function resume(Book $book, BookService $books): CatalogBookResource
    {
        Gate::authorize('update', $book);

        return new CatalogBookResource($books->resume($book));
    }

    // Stub before #45 (fixed data, no database)
    // public function resume(int $book)
    // {
    //     return response()->json([
    //         'data' => [
    //             'id' => 42,
    //             'isbn' => '9788420412146',
    //             'title' => 'Cien años de soledad',
    //             'author' => 'Gabriel García Márquez',
    //             'publisher' => 'Alfaguara',
    //             'publication_year' => 1,
    //             'publication_place' => 'Madrid',
    //             'edition_name' => 'Edición conmemorativa',
    //             'page_count' => 3,
    //             'dimensions' => '21 x 14 cm',
    //             'weight' => 1,
    //             'cover_image_url' => 'https://example.com/storage/cover_image_url.jpg',
    //             'categories' => [
    //                 [
    //                     'code' => 'novel',
    //                     'name' => 'Novela',
    //                 ],
    //             ],
    //             'language' => 'es',
    //             'binding_type' => 'paperback',
    //             'condition' => 'new',
    //             'defects' => ['underlining'],
    //             'is_donation' => true,
    //             'notes' => 'Algún subrayado a lápiz en los primeros capítulos.',
    //             'photos' => [
    //                 [
    //                     'id' => 1,
    //                     'url' => 'https://example.com/storage/url.jpg',
    //                 ],
    //             ],
    //             'status' => 'available',
    //             'distance_km' => 1.2,
    //             'owner' => [
    //                 'id' => 3,
    //                 'username' => 'Ane',
    //                 'photo_url' => 'https://example.com/storage/photo_url.jpg',
    //                 'description' => 'Lectora de novela y ensayo.',
    //                 'languages' => ['es', 'eu'],
    //                 'average_rating' => 4.6,
    //                 'ratings_count' => 5,
    //                 'exchanges_count' => 7,
    //                 'member_since' => '2026-11-15T10:00:00Z',
    //                 'blocked_by_me' => false,
    //             ],
    //             'is_mine' => false,
    //             'created_at' => '2026-11-15T10:00:00Z',
    //         ],
    //     ]);
    // }
}
