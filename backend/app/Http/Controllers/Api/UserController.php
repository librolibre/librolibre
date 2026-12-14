<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\PublicUserResource;
use App\Models\User;
use Dedoc\Scramble\Attributes\Group;
use Dedoc\Scramble\Attributes\Response;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * Public profiles of other users. The route uses auth.optional: visitors and logged-in users can both see them.
 */
#[Group('Users')]
class UserController extends Controller
{
    /**
     * Ver el perfil público de un usuario
     *
     * RF-18. Nunca incluye email ni ubicación.
     */
    #[Response(status: 404, description: 'El recurso no existe o no es visible para el usuario.', type: 'array{message: string}')]
    public function show(User $user, Request $request): PublicUserResource
    {
        // inspect()->authorize(): the same check and the same 404 as Gate::authorize(), written this way so
        // Scramble doesn't document a 403 that this policy never gives
        Gate::inspect('view', $user)->authorize();

        return new PublicUserResource($user);
    }
}
