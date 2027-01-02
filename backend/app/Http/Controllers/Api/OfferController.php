<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreOfferRequest;
use App\Http\Resources\OfferResource;
use App\Models\Offer;
use App\Services\ChatService;
use App\Services\OfferService;
use Dedoc\Scramble\Attributes\Group;
use Dedoc\Scramble\Attributes\Response;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/**
 * Offers: asking for a book, answering, and the delivery. Who may do each thing is OfferPolicy; the rules, OfferService.
 */
#[Group('Offers')]
class OfferController extends Controller
{
    /** Statuses of the «Enviadas» and «Recibidas» tabs: still in progress. */
    private const IN_PROGRESS = ['pending', 'counteroffer', 'accepted'];

    /** Statuses of the «Historial» tab: closed, from either side. */
    private const CLOSED = ['completed', 'rejected', 'cancelled'];

    /**
     * Mostrar lista de mis solicitudes
     *
     * RF-26. Pestañas: `sent` (las que he hecho) y `received` (las de mis libros) muestran las que siguen en curso
     * (`pending`, `counteroffer`, `accepted`); `history` las cerradas de ambos lados (`completed`, `rejected`, `cancelled`).
     * La actividad más reciente primero, 20 por página.
     *
     * `chats`: los chats activos de ambos lados (todos menos `rejected` y `cancelled`, RN-14), con el mensaje más
     * reciente primero.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $filters = $request->validate([
            /** Pestaña: enviadas, recibidas o historial; o `chats`, los chats activos. */
            'inbox' => ['required', 'in:sent,received,history,chats'],
            /** Solo las solicitudes sobre este libro propio (para elegir destinatario de una donación, RF-23). */
            'book_id' => ['sometimes', 'integer', Rule::exists('books', 'id')->where('user_id', $request->user()->id)],
            /** Número de página (20 elementos por página). */
            'page' => ['sometimes', 'integer', 'min:1'],
        ]);
        $viewer = $request->user();

        $offers = match ($filters['inbox']) {
            'sent' => Offer::sentBy($viewer)->withStatus(self::IN_PROGRESS),
            'received' => Offer::receivedBy($viewer)->withStatus(self::IN_PROGRESS),
            'chats' => Offer::involving($viewer)
                ->whereHas('status', fn (Builder $status) => $status->whereNotIn('code', ChatService::READ_ONLY_STATUSES))
                ->latestMessageFirst(),
            default => Offer::involving($viewer)->withStatus(self::CLOSED),
        };

        $offers = $offers
            ->when($filters['book_id'] ?? null, fn (Builder $q, int|string $bookId) => $q->where('book_requested_id', $bookId))
            ->withResourceRelations($viewer)
            ->withUnreadCount($viewer)
            ->withRatedByMe($viewer)
            ->orderByDesc('updated_at')
            ->orderByDesc('id')
            ->paginate(20)
            ->withQueryString();

        return OfferResource::collection($offers);
    }

    /**
     * Proponer un trueque o pedir una donación
     *
     * RF-20, RF-22. Crea una solicitud en status de `pending`, abre su chat y notifica al propietario.
     * Reglas: RN-02 (no se piden libros propios), RN-03 (un libro ofrecido y uno pedido),
     * RN-04 (con `is_donation`, solo donación; sin él, solo trueque), RN-05 y RN-07 (el ofrecido
     * queda `locked`; puede estar en 10 solicitudes abiertas a la vez, y en la siguiente da 409 `OFFER_LIMIT_REACHED`).
     */
    #[Response(status: 409, description: 'La operación incumple una regla de negocio.', type: 'array{message: string, code: string}')]
    public function store(StoreOfferRequest $request, OfferService $offers)
    {
        $offer = $offers->create($request->user(), $request->validated());

        $offer->load(Offer::resourceRelations($request->user()));

        /** @status 201 */
        return new OfferResource($offer);
    }

    /**
     * Ver una solicitud
     *
     * Para las dos partes del intercambio y para los administradores. Si la otra parte me ha bloqueado
     * o ha eliminado su cuenta, aparece como «Usuario desconocido»; un libro que ya no puedo ver
     * (oculto, retirado...) aparece solo con su título y autor.
     */
    #[Response(status: 404, description: 'El recurso no existe o no es visible para el usuario.', type: 'array{message: string}')]
    public function show(Request $request, Offer $offer): OfferResource
    {
        Gate::inspect('view', $offer)->authorize();

        $offer->load(Offer::resourceRelations($request->user()));

        return new OfferResource($offer);
    }

    /**
     * Aceptar una solicitud o una contraoferta
     *
     * RF-21, RF-23. El propietario acepta una solicitud `pending`, o el solicitante acepta la `counteroffer`.
     * Los dos libros pasan a `reserved` (RN-08). Las demás solicitudes abiertas que piden alguno de ellos pasan a
     * `rejected` (RN-06), y las que ofrecían alguno de ellos a `cancelled` (RN-07); sus libros ofrecidos vuelven a
     * estar disponibles si no siguen en otra solicitud abierta. Cada solicitud recibe su tarjeta en el chat y se avisa a
     * las dos partes: quien había ofrecido el libro recibe un solo aviso por todas.
     * Si un libro o un usuario ya no está disponible, 409 `BOOK_NOT_AVAILABLE`.
     */
    #[Response(status: 403, description: 'El usuario no puede aceptar esta solicitud.', type: 'array{message: string}')]
    #[Response(status: 404, description: 'El recurso no existe o no es visible para el usuario.', type: 'array{message: string}')]
    #[Response(status: 409, description: 'La operación incumple una regla de negocio.', type: 'array{message: string, code: string}')]
    public function accept(Request $request, Offer $offer, OfferService $offers): OfferResource
    {
        Gate::authorize('respond', $offer);

        $offer = $offers->accept($offer, $request->user());

        $offer->load(Offer::resourceRelations($request->user()));

        return new OfferResource($offer);
    }

    /**
     * Rechazar una solicitud o una contraoferta
     *
     * El propietario rechaza una solicitud `pending`, o el solicitante rechaza la `counteroffer`.
     * El libro ofrecido vuelve a estar disponible si no está en otra solicitud abierta; el chat recibe la tarjeta
     * `rejected` y la otra parte, la notificación `offer_rejected`.
     */
    #[Response(status: 403, description: 'El usuario no puede rechazar esta solicitud.', type: 'array{message: string}')]
    #[Response(status: 404, description: 'El recurso no existe o no es visible para el usuario.', type: 'array{message: string}')]
    #[Response(status: 409, description: 'La operación incumple una regla de negocio.', type: 'array{message: string, code: string}')]
    public function reject(Request $request, Offer $offer, OfferService $offers): OfferResource
    {
        Gate::authorize('respond', $offer);

        $offer = $offers->reject($offer, $request->user());

        $offer->load(Offer::resourceRelations($request->user()));

        return new OfferResource($offer);
    }

    /**
     * Hacer una contraoferta
     *
     * RN-09. Solo el propietario, solo en trueques `pending` y solo una vez: pide otro libro disponible del
     * solicitante en lugar del ofrecido. El libro anterior vuelve a estar disponible si no está en otra
     * solicitud abierta, el nuevo queda `locked`, la solicitud pasa a `counteroffer` y vuelven a contar los 3 días
     * (RN-10). Después, el solicitante solo acepta o rechaza. Si el nuevo ya está en 10 solicitudes abiertas,
     * 409 `OFFER_LIMIT_REACHED`. Una segunda contraoferta, 409 `COUNTEROFFER_ALREADY_MADE`; en una donación, 409 `INVALID_STATUS`.
     */
    #[Response(status: 403, description: 'El usuario no puede hacer la contraoferta.', type: 'array{message: string}')]
    #[Response(status: 404, description: 'El recurso no existe o no es visible para el usuario.', type: 'array{message: string}')]
    #[Response(status: 409, description: 'La operación incumple una regla de negocio.', type: 'array{message: string, code: string}')]
    public function counteroffer(Request $request, Offer $offer, OfferService $offers): OfferResource
    {
        Gate::authorize('counteroffer', $offer);

        $data = $request->validate([
            /** Otro libro del solicitante, distinto del que ofrecía. */
            'offered_book_id' => ['bail', 'required', 'integer',
                Rule::exists('books', 'id')->where('user_id', $offer->requester_id),
                Rule::notIn(array_filter([$offer->book_offered_id]))],
        ]);

        $offer = $offers->counteroffer($offer, (int) $data['offered_book_id']);

        $offer->load(Offer::resourceRelations($request->user()));

        return new OfferResource($offer);
    }

    /**
     * Cancelar una solicitud
     *
     * El solicitante cancela su solicitud que está en `pending` (RF-24), o cualquiera de las dos partes cancela un
     * intercambio `accepted` antes de que se complete. Los libros vuelven a estar disponibles, el chat recibe la
     * tarjeta `cancelled` y la otra parte la notificación `offer_cancelled`. Desde cualquier otro estado,
     * 409 `INVALID_STATUS`.
     */
    #[Response(status: 403, description: 'El usuario no puede cancelar esta solicitud.', type: 'array{message: string}')]
    #[Response(status: 404, description: 'El recurso no existe o no es visible para el usuario.', type: 'array{message: string}')]
    #[Response(status: 409, description: 'La operación incumple una regla de negocio.', type: 'array{message: string, code: string}')]
    public function cancel(Request $request, Offer $offer, OfferService $offers): OfferResource
    {
        Gate::authorize('cancel', $offer);

        $offer = $offers->cancel($offer, $request->user());

        $offer->load(Offer::resourceRelations($request->user()));

        return new OfferResource($offer);
    }

    /**
     * Confirmar la entrega
     *
     * RF-25, RN-11. Solo en intercambios `accepted` (si no, 409 `INVALID_STATUS`). Con la primera confirmación la
     * solicitud sigue `accepted` y la otra parte recibe la notificación `delivery_pending`. Cuando confirman las dos
     * pasa a `completed`, los libros a `delivered`, y las dos reciben `exchange_completed` para que se valoren.
     * Si solo confirma una, se completa sola a los 3 días. Confirmar otra vez devuelve 200 sin cambiar nada.
     */
    #[Response(status: 403, description: 'El usuario no puede confirmar esta entrega.', type: 'array{message: string}')]
    #[Response(status: 404, description: 'El recurso no existe o no es visible para el usuario.', type: 'array{message: string}')]
    #[Response(status: 409, description: 'La operación incumple una regla de negocio.', type: 'array{message: string, code: string}')]
    public function confirmDelivery(Request $request, Offer $offer, OfferService $offers): OfferResource
    {
        Gate::authorize('participate', $offer);

        $offer = $offers->confirmDelivery($offer, $request->user());

        $offer->load(Offer::resourceRelations($request->user()));

        return new OfferResource($offer);
    }
}
