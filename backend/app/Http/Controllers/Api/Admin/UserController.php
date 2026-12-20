<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Http\Resources\AdminUserDetailResource;
use App\Http\Resources\AdminUserResource;
use App\Models\Offer;
use App\Models\User;
use App\Models\UserReport;
use App\Services\AccountService;
use Dedoc\Scramble\Attributes\Group;
use Dedoc\Scramble\Attributes\Response;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * The admin panel's users. Only admins get here (the admin Gate, #32).
 * The list, the detail (with their exchanges and reports, #127) and suspending or reactivating them (AccountService, #36).
 */
#[Group('Admin')]
class UserController extends Controller
{
    /**
     * Mostrar lista de usuarios
     *
     * RF-34, CU-18. Solo administradores.
     */
    #[Response(status: 403, description: 'El usuario no tiene permiso para esta acción.', type: 'array{message: string}')]
    public function index(Request $request): AnonymousResourceCollection
    {
        $request->validate([
            /** Nombre o email. */
            'q' => ['sometimes', 'string'],
            'status' => ['sometimes', 'in:active,suspended'],
            'page' => ['sometimes', 'integer', 'min:1'],
        ]);

        $users = User::query()
            ->with('profile')
            ->when($request->q, fn ($query, $q) => $query->where(function ($w) use ($q) {
                $w->where('username', 'ilike', "%{$q}%")
                    ->orWhere('email', 'ilike', "%{$q}%");
            }))
            ->when($request->status, fn ($query, $status) => $query->where('status', $status))
            ->withCount('books')
            ->withAvg('ratingsReceived', 'score')
            ->orderBy('username')
            ->paginate(20);

        return AdminUserResource::collection($users);
    }

    /**
     * Ver el detalle de un usuario
     *
     * Libros, intercambios (`offers`), valoraciones, denuncias recibidas (`reports_received`), strikes y acciones de
     * administración. Todas las listas van completas, de lo más reciente a lo más antiguo.
     */
    #[Response(status: 403, description: 'El usuario no tiene permiso para esta acción.', type: 'array{message: string}')]
    #[Response(status: 404, description: 'El recurso no existe o no es visible para el usuario.', type: 'array{message: string}')]
    public function show(Request $request, User $user): AdminUserDetailResource
    {
        $user->load([
            'profile',
            'books' => fn ($q) => $q->latest(),
            'ratingsReceived' => fn ($q) => $q->with('rater')->latest(),
            // Las acciones sobre la cuenta, no las que hizo como admin - Laurence
            'actionsReceived' => fn ($q) => $q->with('admin')->latest(),
            'reportsReceived' => fn ($q) => $q->with(UserReport::adminRelations())->latest()->orderByDesc('id'),
        ])->loadCount('books');

        // Both sides at once, the ones they made and the ones for their books, so it isn't one of User's relations
        $user->setRelation('exchanges', Offer::involving($user)
            ->withResourceRelations($request->user())
            ->withUnreadCount($request->user())
            ->withRatedByMe($request->user())
            ->latest()
            ->orderByDesc('id')
            ->get());

        return new AdminUserDetailResource($user);
    }

    /**
     * Suspender una cuenta
     *
     * RN-17. No se puede suspender a un admin, ni por supuesto a uno mismo (RN-19).
     */
    #[Response(status: 403, description: 'El usuario no tiene permiso para esta acción.', type: 'array{message: string}')]
    #[Response(status: 409, description: 'La operación incumple una regla de negocio.', type: 'array{message: string, code: string}')]
    public function suspend(AccountService $accounts, Request $request, User $user): AdminUserResource
    {
        $validated = $request->validate([
            /** Motivo de la decisión (queda registrado). */
            'reason' => ['required', 'string', 'max:500'],
        ]);

        $accounts->suspend($user, $request->user(), $validated['reason']);

        return new AdminUserResource($user->fresh());
    }

    /**
     * Reactivar una cuenta
     *
     * RN-26. La cuenta vuelve a estar activa y el contador de strikes vuelve a cero; el historial de
     * denuncias y acciones se conserva. Solo se puede reactivar una cuenta suspendida (si no, `409`
     * con `INVALID_STATUS`). El usuario vuelve a entrar con Google: sus sesiones anteriores no se recuperan.
     */
    #[Response(status: 403, description: 'El usuario no tiene permiso para esta acción.', type: 'array{message: string}')]
    #[Response(status: 409, description: 'La operación incumple una regla de negocio.', type: 'array{message: string, code: string}')]
    public function reactivate(AccountService $accounts, Request $request, User $user): AdminUserResource
    {
        $validated = $request->validate([
            /** Motivo de la decisión (queda registrado). */
            'reason' => ['required', 'string', 'max:500'],
        ]);

        $accounts->reactivate($user, $request->user(), $validated['reason']);

        return new AdminUserResource($user->fresh());
    }
}
