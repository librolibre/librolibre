<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Deletes tokens that expired more than 24 hours ago (tokens last 30 days, see config/sanctum.php)
Schedule::command('sanctum:prune-expired --hours=24')->daily();
// RN-10: cancels the offers with no answer in 3 days. onOneServer: only one instance runs it if there are several
Schedule::command('offers:expire')->hourly()->withoutOverlapping()->onOneServer();
// RN-11: completes the exchanges only one party confirmed, 3 days later
Schedule::command('offers:complete')->hourly()->withoutOverlapping()->onOneServer();
