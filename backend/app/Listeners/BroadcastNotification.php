<?php

namespace App\Listeners;

use App\Events\NotificationReceived;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Notifications\Events\NotificationSent;
use Illuminate\Support\Facades\DB;

/**
 * Every notification saved in the database also goes out live (#67). Laravel fires NotificationSent for each one, so
 * the classes in app/Notifications don't need to know, and new ones are covered too. Laravel finds this listener
 * by itself (app/Listeners).
 *
 * After the commit: many are sent inside a transaction (accepting an offer...), and nobody should hear of something
 * that was rolled back. Rescued: a Reverb that is down only logs an error, GET /notifications still has it.
 */
class BroadcastNotification
{
    public function handle(NotificationSent $event): void
    {
        $saved = $event->response;

        if ($event->channel !== 'database' || ! $saved instanceof DatabaseNotification) {
            return;
        }

        DB::afterCommit(fn () => rescue(fn () => event(new NotificationReceived($saved))));
    }
}
