<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\UserSummaryResource;
use App\Models\User;
use App\Services\BlockService;
use Dedoc\Scramble\Attributes\Group;
use Dedoc\Scramble\Attributes\Response;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;

/**
 * The people I have blocked (#73). Nobody can see who has blocked them.
 */
#[Group('Blocks')]
class BlockController extends Controller
{
    public function __construct(
        private readonly BlockService $blocks,
    ) {}

    /**
     * Mostrar una lista de los usuarios que han sido bloqueados por el usuario
     *
     * Ordenados por nombre, sin paginar. No incluye las cuentas eliminadas.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        return UserSummaryResource::collection(
            $request->user()->blockedUsers()->where('status', '!=', 'deleted')->orderBy('username')->orderBy('users.id')->get()
        );
    }

    /**
     * Bloquear a un usuario
     *
     * RF-32, RN-15. Ninguno de los dos ve ya los libros del otro en el catálogo ni puede enviarle solicitudes ni
     * mensajes, y el bloqueado recibe `404` en mi perfil y en mis libros. Cancela las solicitudes abiertas
     * (`pending` y `counteroffer`) entre los dos; las aceptadas siguen adelante. Al bloqueado no se le dice que es
     * por un bloqueo. `409 ALREADY_BLOCKED` si ya estaba bloqueado.
     */
    #[Response(status: 409, description: 'La operación incumple una regla de negocio.', type: 'array{message: string, code: string}')]
    public function store(Request $request): \Illuminate\Http\Response
    {
        $data = $request->validate([
            /** No puede ser yo mismo ni una cuenta eliminada. */
            'user_id' => [
                'bail', 'required', 'integer',
                Rule::notIn([$request->user()->id]),
                Rule::exists('users', 'id')->whereNot('status', 'deleted'),
            ],
        ], [
            'user_id.not_in' => 'No puedes bloquearte a ti mismo.',
        ]);

        $this->blocks->block($request->user(), User::findOrFail($data['user_id']));

        return response()->noContent();
    }

    /**
     * Desbloquear a un usuario
     *
     * Sus libros vuelven a verse. Las solicitudes que se cancelaron al bloquearlo siguen canceladas.
     * `404` si no lo tenía bloqueado.
     */
    #[Response(status: 404, description: 'El recurso no existe o no es visible para el usuario.', type: 'array{message: string}')]
    public function destroy(Request $request, int $user): \Illuminate\Http\Response
    {
        abort_unless($this->blocks->unblock($request->user(), $user), 404, 'El recurso no existe o no es visible para el usuario.');

        return response()->noContent();
    }
}
