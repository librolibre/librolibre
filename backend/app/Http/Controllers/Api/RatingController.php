<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\RatingResource;
use App\Models\Offer;
use App\Services\RatingService;
use Dedoc\Scramble\Attributes\Group;
use Dedoc\Scramble\Attributes\Response;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * Rating the other party of an exchange (#71). Seeing someone's ratings is UserRatingController.
 */
#[Group('Ratings')]
class RatingController extends Controller
{
    public function __construct(
        private readonly RatingService $ratings,
    ) {}

    /**
     * Valorar a la otra parte
     *
     * Solo en solicitudes `completed` (si no, `409 INVALID_STATUS`) y una vez por parte (`409 ALREADY_RATED`, RN-12).
     * No se publica hasta que valoran las dos (RN-13): la segunda valoración publica las dos a la vez
     * (`is_published: true`) y cada parte recibe una notificación `rating_published`. No se puede cambiar.
     * Cualquiera que no sea parte recibe `404`, y un administrador `403`.
     */
    #[Response(status: 403, description: 'El usuario no tiene permiso para esta acción.', type: 'array{message: string}')]
    #[Response(status: 404, description: 'El recurso no existe o no es visible para el usuario.', type: 'array{message: string}')]
    #[Response(status: 409, description: 'La operación incumple una regla de negocio.', type: 'array{message: string, code: string}')]
    public function store(Request $request, Offer $offer): JsonResponse
    {
        Gate::authorize('participate', $offer);

        $data = $request->validate([
            /** De 1 a 5 estrellas. */
            'score' => ['required', 'integer', 'min:1', 'max:5'],
            'comment' => ['nullable', 'string', 'max:500'],
        ]);

        $rating = $this->ratings->rate($offer, $request->user(), (int) $data['score'], $data['comment'] ?? null);

        // Read again from the database (is_published), so the 201 is given by hand
        return (new RatingResource($rating))->response()->setStatusCode(201);
    }
}
