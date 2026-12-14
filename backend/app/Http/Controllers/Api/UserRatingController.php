<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\RatingResource;
use App\Models\User;
use Dedoc\Scramble\Attributes\Group;
use Dedoc\Scramble\Attributes\Response;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;

/**
 * A user's published ratings (#49). The route uses auth.optional: visitors and logged-in users can both see them.
 */
#[Group('Users')]
class UserRatingController extends Controller
{
    /**
     * Ver las valoraciones publicadas de otros usuarios
     *
     * Solo las publicadas (RN-13): las dos partes del intercambio se han valorado. De la más reciente a la más
     * antigua, 20 por página. 404 si la cuenta está eliminada o si ese usuario me ha bloqueado, como su perfil.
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

        $ratings = $user->publishedRatingsReceived()
            ->withIsPublished()
            ->with('rater')
            ->latest()
            ->orderByDesc('id')
            ->paginate(20)
            ->withQueryString();

        return RatingResource::collection($ratings);
    }
}
