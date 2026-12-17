<?php

namespace App\Console\Commands;

use App\Exceptions\BusinessRuleException;
use App\Models\Offer;
use App\Services\OfferService;
use Illuminate\Console\Command;

/**
 * php artisan offers:expire — RN-10: open offers (pending or counteroffer) with no answer in 3 days are cancelled,
 * their offered book is free again, the chat gets the cancelled card and both parties are notified.
 * Scheduled every hour in routes/console.php. Each offer in its own transaction: one failing doesn't stop the rest.
 */
class ExpireOffers extends Command
{
    protected $signature = 'offers:expire';

    protected $description = 'Cancela las solicitudes sin respuesta en 3 días (RN-10)';

    public function handle(OfferService $offers): int
    {
        $expired = 0;

        Offer::withStatus(Offer::OPEN_STATUSES)
            ->where('expires_at', '<=', now())
            ->chunkById(100, function ($chunk) use ($offers, &$expired) {
                foreach ($chunk as $offer) {
                    try {
                        $expired += $offers->expire($offer) ? 1 : 0;
                    } catch (BusinessRuleException) {
                        // Someone made a counteroffer while we were reading it: it isn't expired any more
                    }
                }
            });

        $this->info("Solicitudes caducadas: {$expired}.");

        return self::SUCCESS;
    }
}
