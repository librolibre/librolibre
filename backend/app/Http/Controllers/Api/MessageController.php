<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\MessageResource;
use App\Models\Offer;
use App\Services\ChatService;
use Dedoc\Scramble\Attributes\Group;
use Dedoc\Scramble\Attributes\Response;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;

/**
 * The chat of an offer (#69): reading, writing and marking as read. For now over REST only: the front end asks
 * for new messages again from time to time; real time with Reverb comes after.
 * Anyone who isn't a party gets 404 (OfferPolicy). An admin can read a chat only while the offer has an open report,
 * and never write in it or mark it as read (403).
 */
#[Group('Chat')]
class MessageController extends Controller
{
    private const PER_PAGE = 20;

    public function __construct(
        private readonly ChatService $chat,
    ) {}

    /**
     * Leer la conversación de una solicitud
     *
     * Los mensajes escritos por las dos partes y las tarjetas de los eventos de la solicitud (sin `sender`), de
     * los más recientes a los más antiguos, 20 por página. Paginación por cursor: para ver los anteriores se pide
     * `?cursor=` con el `meta.next_cursor` de la respuesta; así los mensajes nuevos no desplazan las páginas.
     * Pueden leerla las dos partes. Un administrador, solo mientras la solicitud tenga una denuncia abierta (para
     * resolverla); si no, `403`. No marca nada como leído: para eso está `POST messages/read`.
     */
    #[Response(status: 403, description: 'El usuario no tiene permiso para esta acción.', type: 'array{message: string}')]
    #[Response(status: 404, description: 'El recurso no existe o no es visible para el usuario.', type: 'array{message: string}')]
    public function index(Request $request, Offer $offer): AnonymousResourceCollection
    {
        $request->validate([
            'cursor' => ['sometimes', 'string'],
        ]);

        Gate::authorize('readChat', $offer);

        $messages = $offer->messages()
            ->with('sender')
            // The id grows with time, and two messages in the same second still keep their order
            ->orderByDesc('id')
            ->cursorPaginate(self::PER_PAGE)
            ->withQueryString();

        return MessageResource::collection($messages);
    }

    /**
     * Enviar un mensaje
     *
     * Solo las dos partes. De 1 a 1000 caracteres (sin contar los espacios del principio y del final).
     * `409 CHAT_READ_ONLY` si la solicitud está rechazada o cancelada, también si caducó (RN-14);
     * `409 USER_BLOCKED` si una de las dos partes ha bloqueado a la otra (RN-15). La otra parte recibe una
     * notificación `message_received`, solo una mientras no la lea.
     */
    #[Response(status: 403, description: 'El usuario no tiene permiso para esta acción.', type: 'array{message: string}')]
    #[Response(status: 404, description: 'El recurso no existe o no es visible para el usuario.', type: 'array{message: string}')]
    #[Response(status: 409, description: 'La operación incumple una regla de negocio.', type: 'array{message: string, code: string}')]
    public function store(Request $request, Offer $offer): MessageResource
    {
        Gate::authorize('participate', $offer);

        $data = $request->validate([
            'body' => ['required', 'string', 'max:1000'],
        ]);

        return new MessageResource($this->chat->send($offer, $request->user(), $data['body']));
    }

    /**
     * Marcar la conversación como leída
     *
     * Solo las dos partes. Mi `unread_messages` de esta solicitud pasa a 0 y mi notificación `message_received`
     * de este chat queda leída.
     */
    #[Response(status: 403, description: 'El usuario no tiene permiso para esta acción.', type: 'array{message: string}')]
    #[Response(status: 404, description: 'El recurso no existe o no es visible para el usuario.', type: 'array{message: string}')]
    public function markAsRead(Request $request, Offer $offer): \Illuminate\Http\Response
    {
        Gate::authorize('participate', $offer);

        $this->chat->markRead($offer, $request->user());

        return response()->noContent();
    }
}
