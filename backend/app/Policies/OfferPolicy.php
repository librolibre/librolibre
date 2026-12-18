<?php

namespace App\Policies;

use App\Models\Offer;
use App\Models\User;
use App\Models\UserReport;
use Illuminate\Auth\Access\Response;

/**
 * Who can see an offer and whose turn it is to act on it (#65). Who may act depends on the status
 * (the owner answers a pending offer, the requester a counteroffer). In a status where nobody may act,
 * both parties pass, so OfferService answers 409 INVALID_STATUS, which tells them more than a 403.
 *
 * Whoever cannot see the offer gets 404 for every action, as if it didn't exist. Someone who can see it
 * but whose role doesn't allow the action gets 403 (the owner cancelling, an admin answering...).
 */
class OfferPolicy
{
    private const FORBIDDEN = 'El usuario no tiene permiso para esta acción.';

    /** The two parties, and any admin (they can look at every offer, but not act on it). The chat is readChat. */
    public function view(User $user, Offer $offer): Response
    {
        return $offer->isParty($user) || $user->isAdmin()
            ? Response::allow()
            : Response::denyAsNotFound('El recurso no existe o no es visible para el usuario.');
    }

    /** Accept, reject or make a counteroffer: the owner answers a pending offer, the requester a counteroffer. */
    public function respond(User $user, Offer $offer): Response
    {
        $allowed = match ($offer->status->code) {
            'pending' => $offer->isOwner($user),
            'counteroffer' => $offer->isRequester($user),
            default => $offer->isParty($user),
        };

        return $this->onlyIf($allowed, $user, $offer);
    }

    /**
     * Counteroffer (RN-09): only the owner. They pass while it is open, also in counteroffer, so a second one
     * gets 409 COUNTEROFFER_ALREADY_MADE rather than 403; the requester never counteroffers.
     */
    public function counteroffer(User $user, Offer $offer): Response
    {
        $allowed = in_array($offer->status->code, Offer::OPEN_STATUSES, true)
            ? $offer->isOwner($user)
            : $offer->isParty($user);

        return $this->onlyIf($allowed, $user, $offer);
    }

    /** Cancel: the requester while it is pending (RF-24); either party once accepted (#63). */
    public function cancel(User $user, Offer $offer): Response
    {
        $allowed = $offer->status->code === 'pending'
            ? $offer->isRequester($user)
            : $offer->isParty($user);

        return $this->onlyIf($allowed, $user, $offer);
    }

    /**
     * Read the chat: the two parties. An admin only while the offer has an open report (#77): reporting from a chat
     * lets the admins look at it to resolve it, and once it is resolved the chat is private again. Without one,
     * an admin still sees the offer, but not its messages (403).
     */
    public function readChat(User $user, Offer $offer): Response
    {
        $view = $this->view($user, $offer);

        if ($view->denied() || $offer->isParty($user)) {
            return $view;
        }

        return UserReport::where('offer_id', $offer->id)->where('status', 'open')->exists()
            ? Response::allow()
            : Response::deny('Solo puedes ver los mensajes de una solicitud con una denuncia abierta.');
    }

    /** Confirm the delivery, write in the chat, mark it as read and rate: either party, never an admin who only looks. */
    public function participate(User $user, Offer $offer): Response
    {
        return $this->onlyIf($offer->isParty($user), $user, $offer);
    }

    /** 404 if they can't even see the offer, otherwise 403 unless $allowed. */
    private function onlyIf(bool $allowed, User $user, Offer $offer): Response
    {
        $view = $this->view($user, $offer);

        if ($view->denied()) {
            return $view;
        }

        return $allowed ? Response::allow() : Response::deny(self::FORBIDDEN);
    }
}
