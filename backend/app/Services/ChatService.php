<?php

namespace App\Services;

use App\Exceptions\BusinessRuleException;
use App\Models\Message;
use App\Models\Offer;
use App\Models\User;
use App\Notifications\MessageReceived;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Facades\DB;

/**
 * The chat of an offer (#69): writing and reading. The cards for offer events are written by OfferService;
 * here only the messages people write. OfferPolicy::participate already checked the user is a party.
 */
class ChatService
{
    /** RN-14: once an offer is rejected or cancelled (expired ones too) the chat stays, but nobody can write in it. */
    public const READ_ONLY_STATUSES = ['rejected', 'cancelled'];

    /**
     * RF-28: writes $body in the chat. All or nothing: the message and the notification.
     *
     * @throws BusinessRuleException CHAT_READ_ONLY, USER_BLOCKED
     */
    public function send(Offer $offer, User $sender, string $body): Message
    {
        return DB::transaction(function () use ($offer, $sender, $body) {
            // Locked, so an accept or a reject that lands at the same time either happens before (and we see it) or waits
            $locked = Offer::with(['status', 'requester', 'requestedBook.user'])->lockForUpdate()->findOrFail($offer->id);
            $other = $this->otherParty($locked, $sender);

            if (in_array($locked->status->code, self::READ_ONLY_STATUSES, true)) {
                throw new BusinessRuleException('CHAT_READ_ONLY', 'Esta conversación está cerrada: ya no se pueden enviar mensajes.');
            }

            // RN-15: a block in either direction
            if ($sender->hasBlocked($other) || $other->hasBlocked($sender)) {
                throw new BusinessRuleException('USER_BLOCKED', 'No puedes escribir a este usuario.');
            }

            $message = $locked->messages()->make(['type' => 'text', 'body' => $body]);
            $message->sender()->associate($sender);
            $message->save();

            // The sender's last read isn't moved here: timestamps are whole seconds, so a reply in the same second
            // would look already read. My own messages never count as unread anyway (Offer::withUnreadMessages).

            if (! $this->hasUnreadMessageNotification($other, $locked)) {
                $other->notify(new MessageReceived($locked, $sender));
            }

            return $message->setRelation('sender', $sender);
        });
    }

    /**
     * Marks the chat as read for $reader: unread_messages goes to 0, and so does its message_received notification.
     * updated_at doesn't change: reading isn't activity, and it orders the sent and received lists.
     */
    public function markRead(Offer $offer, User $reader): void
    {
        DB::transaction(function () use ($offer, $reader) {
            Offer::withoutTimestamps(fn () => $offer->forceFill([$this->lastReadColumn($offer, $reader) => now()])->save());

            $this->messageNotifications($reader, $offer)->update(['read_at' => now()]);
        });
    }

    private function hasUnreadMessageNotification(User $user, Offer $offer): bool
    {
        return $this->messageNotifications($user, $offer)->exists();
    }

    /**
     * $user's unread message_received notifications for this chat. data is a text column, hence the cast.
     *
     * @return MorphMany<DatabaseNotification, User>
     */
    private function messageNotifications(User $user, Offer $offer): MorphMany
    {
        return $user->unreadNotifications()
            ->where('type', MessageReceived::class)
            ->whereRaw("(data::jsonb #>> '{link,id}')::bigint = ?", [$offer->id]);
    }

    private function lastReadColumn(Offer $offer, User $user): string
    {
        return $offer->isRequester($user) ? 'requester_last_read_at' : 'owner_last_read_at';
    }

    private function otherParty(Offer $offer, User $user): User
    {
        return $offer->isRequester($user) ? $offer->requestedBook->user : $offer->requester;
    }
}
