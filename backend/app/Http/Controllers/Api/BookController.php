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

/**
 * The books: show() (#49), store() (#39), update(), destroy(), pause() and resume() (#45).
 * Who can see or change a book is BookPolicy; the status rules are BookService.
 */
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

        $book->loadMissing(['categories', 'defects', 'language', 'bindingType', 'condition', 'photos', 'user.languages']);

        $viewer = $request->user();
        $book->setAttribute('distance_km', $viewer?->distanceTo($book->user));

        return new CatalogBookResource($book);
    }

    /**
     * Publicar un libro
     *
     * RF-06 a RF-11. Se crea automaticamente en estado `available`.
     */
    #[Response(status: 422, description: 'Error de validación.', type: 'array{message: string, errors: array}')]
    public function store(StoreBookRequest $request, BookService $books)
    {
        $book = $books->create($request->user(), $request->validated());

        /** @status 201 */
        return (new CatalogBookResource($book))->response()->setStatusCode(201);
    }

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
        return new CatalogBookResource($books->update($book, $request->validated()));
    }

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
}
