<?php

namespace App\Models;

use App\Events\MessageSent;
use Database\Factories\MessageFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\DB;

// offer_id and user_sender_id are set by our code, never by the request.
#[Fillable(['type', 'body', 'payload'])]
class Message extends Model
{
    /** @use HasFactory<MessageFactory> */
    use HasFactory;

    /**
     * Every new message, a party's or a card, goes out live to the chat (#69). After the commit, so nobody hears of a
     * message that was rolled back; and rescued, so a Reverb that is down only logs an error: the message is
     * already saved, and GET /messages still has it.
     */
    protected static function booted(): void
    {
        static::created(function (Message $message) {
            DB::afterCommit(fn () => rescue(fn () => event(new MessageSent($message))));
        });
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'payload' => 'array',
        ];
    }

    /** @return BelongsTo<Offer, $this> */
    public function offer(): BelongsTo
    {
        return $this->belongsTo(Offer::class);
    }

    // null for system cards (accepted, counteroffer...)
    /** @return BelongsTo<User, $this> */
    public function sender(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_sender_id');
    }
}
