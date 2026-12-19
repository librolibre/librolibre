<?php

namespace App\Console\Commands;

use App\Models\Offer;
use App\Services\OfferService;
use Illuminate\Console\Command;

/**
 * php artisan offers:complete — RN-11: accepted exchanges where only one party confirmed the delivery are completed
 * 3 days after that confirmation, and both are notified. Scheduled every hour in routes/console.php.
 * Each offer in its own transaction, like offers:expire.
 */
class CompleteOffers extends Command
{
    protected $signature = 'offers:complete';

    protected $description = 'Completa los intercambios que solo ha confirmado una parte, a los 3 días (RN-11)';

    public function handle(OfferService $offers): int
    {
        $completed = 0;
        $deadline = now()->subDays(Offer::DELIVERY_DAYS);

        Offer::withStatus(['accepted'])
            ->where(fn ($q) => $q->where('requester_confirmed_at', '<=', $deadline)->orWhere('owner_confirmed_at', '<=', $deadline))
            ->chunkById(100, function ($chunk) use ($offers, &$completed) {
                foreach ($chunk as $offer) {
                    $completed += $offers->completeOverdue($offer) ? 1 : 0;
                }
            });

        $this->info("Intercambios completados: {$completed}.");

        return self::SUCCESS;
    }
}
