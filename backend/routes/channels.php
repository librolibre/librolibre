<?php

use App\Models\Offer;
use App\Models\User;
use Illuminate\Support\Facades\Broadcast;

/*
|--------------------------------------------------------------------------
| Broadcast channels (#69)
|--------------------------------------------------------------------------
| Echo asks POST /api/broadcasting/auth (Sanctum token) before subscribing to a private channel.
| The {offer} in the name is bound like a route parameter.
*/

// The chat of an offer: only its two parties hear the new messages (MessageSent)
Broadcast::channel('offer.{offer}', fn (User $user, Offer $offer) => $offer->isParty($user));
