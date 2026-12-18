<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\CatalogBookResource;
use App\Models\Book;
use App\Models\User;
use Dedoc\Scramble\Attributes\Group;
use Dedoc\Scramble\Attributes\Response;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;

/**
 * Another user's library, from their public profile (#49, RF-18). The route uses auth.optional: visitors and
 * logged-in users can both see it. My own books, in every status, are GET /me/books.
 */
#[Group('Users')]
class UserBookController extends Controller
{
    /** The same books the catalogue shows: the rest (paused, hidden, withdrawn, delivered) are only the owner's business. */
    private const VISIBLE_STATUSES = ['available', 'locked', 'reserved'];

    /**
     * Ver los libros publicados de otro usuario
     *
     * RF-18. Los libros de su perfil, con el mismo formato que el catálogo: solo `available`, `locked` y `reserved`
     * (los reservados con `status: reserved`), del más reciente al más antiguo, 20 por página.
     * 404 si la cuenta está eliminada o si ese usuario me ha bloqueado, como su perfil. Si soy yo quien lo ha
     * bloqueado, veo sus libros con `owner.blocked_by_me: true`. Los de un usuario suspendido no se muestran
     * (lista vacía), igual que en el catálogo. `distance_km` es la distancia hasta el propietario.
     */
    #[Response(status: 404, description: 'El recurso no existe o no es visible para el usuario.', type: 'array{message: string}')]
    public function index(Request $request, User $user): AnonymousResourceCollection
    {
        $request->validate([
            'page' => ['sometimes', 'integer', 'min:1'],
        ]);

        // inspect()->authorize(): the same check and the same 404 as Gate::authorize(), written this way so
        // Scramble doesn't document a 403 that this policy never gives
        Gate::inspect('view', $user)->authorize();

        $viewer = $request->user();

        $books = Book::query()
            ->where('user_id', $user->id)
            ->whereIn('status', self::VISIBLE_STATUSES)
            // A suspended user's books are not offered anywhere (their profile is still visible)
            ->whereRelation('user', 'status', 'active')
            ->latest()
            ->orderByDesc('id')
            ->withCardRelations($viewer)
            ->paginate(20)
            ->withQueryString();

        // Every book is the same owner's, so the distance is the same for all: worked out once, not in SQL
        $distance = $viewer?->distanceTo($user);
        $books->getCollection()->each(fn (Book $book) => $book->setAttribute('distance_km', $distance));

        return CatalogBookResource::collection($books);
    }
}
