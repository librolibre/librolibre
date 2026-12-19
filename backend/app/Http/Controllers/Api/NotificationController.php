<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\NotificationResource;
use Dedoc\Scramble\Attributes\Group;
use Dedoc\Scramble\Attributes\Response;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Str;

/**
 * My notifications (#67): the list, the unread count and marking them as read. They are created where things happen
 * (OfferService, ChatService, BookService) and also go out live: see BroadcastNotification.
 * Every query starts from the logged-in user, so nobody reaches someone else's.
 */
#[Group('Notifications')]
class NotificationController extends Controller
{
    /**
     * Mostrar lista de mis notificaciones
     *
     * Ordenadas por fecha, las más recientes primero (CU-15), 20 por página. No marca nada como leído.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $request->validate([
            /** `1`: solo las que no he leído. */
            'unread_only' => ['sometimes', 'boolean'],
            'page' => ['sometimes', 'integer', 'min:1'],
        ]);

        // notifications() already sorts by newest; the id keeps the pages stable when several share the same second
        $notifications = $request->user()->notifications()
            ->when($request->boolean('unread_only'), fn ($query) => $query->whereNull('read_at'))
            ->orderByDesc('id')
            ->paginate(20)
            ->withQueryString();

        return NotificationResource::collection($notifications);
    }

    /**
     * Contador de las notificaciones sin leer
     *
     * Para el contador del menú.
     */
    public function unreadCount(Request $request): JsonResponse
    {
        return response()->json([
            'count' => $request->user()->unreadNotifications()->count(),
        ]);
    }

    /**
     * Marcar todas como leídas
     */
    public function markAllAsRead(Request $request): \Illuminate\Http\Response
    {
        $request->user()->unreadNotifications()->update(['read_at' => now()]);

        return response()->noContent();
    }

    /**
     * Marcar una notificación como leída
     *
     * Si ya estaba leída no cambia nada. `404` si no existe o es de otro usuario.
     */
    #[Response(status: 404, description: 'El recurso no existe o no es visible para el usuario.', type: 'array{message: string}')]
    public function markAsRead(Request $request, string $notification): \Illuminate\Http\Response
    {
        // The route only checks the characters, and PostgreSQL fails (500) with a malformed UUID
        abort_unless(Str::isUuid($notification), 404, 'El recurso no existe o no es visible para el usuario.');

        $request->user()->notifications()->findOrFail($notification)->markAsRead();

        return response()->noContent();
    }
}
