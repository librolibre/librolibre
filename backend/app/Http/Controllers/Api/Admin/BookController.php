<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Http\Resources\CatalogBookResource;
use App\Models\Book;
use App\Services\BookService;
use Dedoc\Scramble\Attributes\Group;
use Dedoc\Scramble\Attributes\Response;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;

/**
 * The admin's book list, and hiding and restoring books (#53). The rules are in BookService (hide, restore).
 */
#[Group('Admin')]
class BookController extends Controller
{
    private const STATUSES = ['available', 'locked', 'reserved', 'delivered', 'paused', 'hidden', 'withdrawn'];

    /**
     * Mostrar lista de los libros publicados
     *
     * RF-35, CU-19. Todos los libros, en cualquier estado y de cualquier propietario (también suspendidos).
     * `q` busca en el título, el autor y el nombre de usuario del propietario, sin distinguir mayúsculas.
     * Del más reciente al más antiguo, 20 por página.
     */
    #[Response(status: 403, description: 'El usuario no tiene permiso para esta acción.', type: 'array{message: string}')]
    public function index(Request $request): AnonymousResourceCollection
    {
        $filters = $request->validate([
            /** Título, autor o nombre de usuario del propietario. */
            'q' => ['sometimes', 'string', 'max:255'],
            'status' => ['sometimes', Rule::in(self::STATUSES)],
            'page' => ['sometimes', 'integer', 'min:1'],
        ]);

        $books = Book::query()
            ->when($filters['q'] ?? null, function (Builder $query, string $q) {
                // % and _ typed by the admin are searched as text, not as wildcards
                $like = '%'.addcslashes($q, '%_\\').'%';
                $query->where(fn (Builder $w) => $w
                    ->where('title', 'ilike', $like)
                    ->orWhere('author', 'ilike', $like)
                    ->orWhereHas('user', fn (Builder $owner) => $owner->where('username', 'ilike', $like)));
            })
            ->when($filters['status'] ?? null, fn (Builder $query, string $status) => $query->where('status', $status))
            ->latest()
            ->orderByDesc('id')
            ->withCardRelations($request->user())
            ->paginate(20)
            ->withQueryString();

        return CatalogBookResource::collection($books);
    }

    /**
     * Ocultar un libro
     *
     * RN-18. Pasa a `hidden`: deja de verse en el catálogo y en la ficha pública (solo lo ve su propietario).
     * Se registra en `admin_actions` y se avisa al propietario con el motivo (notificación `book_hidden`).
     * Se puede ocultar un libro `available`, `locked` o `paused`; uno ya oculto, retirado o entregado da
     * `409` con `code: INVALID_STATUS`. Si el libro está reservado, hay que enviar `confirm_cancellation: true`
     * (CU-19, 4b); si no, responde `409` con `code: BOOK_RESERVED`. Cancela sus solicitudes en curso
     * y avisa a la otra parte, sin el motivo.
     */
    #[Response(status: 403, description: 'El usuario no tiene permiso para esta acción.', type: 'array{message: string}')]
    #[Response(status: 404, description: 'El recurso no existe o no es visible para el usuario.', type: 'array{message: string}')]
    #[Response(status: 409, description: 'La operación incumple una regla de negocio.', type: 'array{message: string, code: string}')]
    public function hide(Request $request, Book $book, BookService $books): CatalogBookResource
    {
        $data = $request->validate([
            'reason' => ['required', 'string', 'max:500'],
            /** `true` si el administrador ha confirmado que se cancelará el intercambio de un libro reservado. */
            'confirm_cancellation' => ['sometimes', 'boolean'],
        ]);

        return new CatalogBookResource(
            $books->hide($book, $request->user(), $data['reason'], $request->boolean('confirm_cancellation')),
        );
    }

    /**
     * Restaurar un libro oculto
     *
     * Vuelve a `available`, se registra en `admin_actions` y se avisa al propietario (notificación
     * `book_restored`). Un libro que no está oculto da `409` con `code: INVALID_STATUS`.
     */
    #[Response(status: 403, description: 'El usuario no tiene permiso para esta acción.', type: 'array{message: string}')]
    #[Response(status: 404, description: 'El recurso no existe o no es visible para el usuario.', type: 'array{message: string}')]
    #[Response(status: 409, description: 'La operación incumple una regla de negocio.', type: 'array{message: string, code: string}')]
    public function restore(Request $request, Book $book, BookService $books): CatalogBookResource
    {
        return new CatalogBookResource($books->restore($book, $request->user()));
    }
}
