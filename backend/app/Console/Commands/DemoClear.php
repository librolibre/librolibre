<?php

namespace App\Console\Commands;

use App\Models\AdminAction;
use App\Models\Book;
use App\Models\Offer;
use App\Models\User;
use App\Models\UserReport;
use Database\Seeders\DemoSeeder;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * php artisan demo:clear — removes all the demo data (#14): the users @demo.librolibre.test and everything
 * that points to them. Real users and their data are never touched.
 * Run it before the app goes live (#80). Safe to run again: with no demo data it does nothing.
 */
class DemoClear extends Command
{
    protected $signature = 'demo:clear {--force : No pedir confirmación}';

    protected $description = 'Borra todos los datos de prueba: usuarios @'.DemoSeeder::EMAIL_DOMAIN.' y lo que dependa de ellos (#14)';

    public function handle(): int
    {
        if (! $this->option('force')
            && ! $this->confirm('¿Borrar todos los datos de prueba (usuarios @'.DemoSeeder::EMAIL_DOMAIN.' y sus libros)?')) {
            $this->info('No se ha borrado nada.');

            return self::SUCCESS;
        }

        $userIds = User::where('email', 'like', '%@'.DemoSeeder::EMAIL_DOMAIN)->pluck('id');

        if ($userIds->isEmpty()) {
            $this->info('No hay datos de prueba.');

            return self::SUCCESS;
        }

        $bookIds = Book::whereIn('user_id', $userIds)->pluck('id');
        $photoPaths = User::whereIn('id', $userIds)->whereNotNull('photo_path')->pluck('photo_path');

        // All or nothing; the order respects the foreign keys (children first)
        DB::transaction(function () use ($userIds, $bookIds) {
            $this->deleteOffersAndReports($userIds, $bookIds);

            AdminAction::whereIn('admin_id', $userIds)
                ->orWhere(fn ($query) => $query->where('target_type', 'user')->whereIn('target_id', $userIds))
                ->orWhere(fn ($query) => $query->where('target_type', 'book')->whereIn('target_id', $bookIds))
                ->delete();

            // Tokens and notifications are polymorphic (no foreign key): deleted by hand
            DB::table('personal_access_tokens')->where('tokenable_type', User::class)->whereIn('tokenable_id', $userIds)->delete();
            DB::table('notifications')->where('notifiable_type', User::class)->whereIn('notifiable_id', $userIds)->delete();

            Book::whereIn('id', $bookIds)->delete();

            User::whereIn('id', $userIds)->delete();
        });

        Storage::disk(config('filesystems.photos_disk'))->delete($photoPaths->all());

        $this->info("Borrados {$userIds->count()} usuarios de prueba y {$bookIds->count()} libros.");

        return self::SUCCESS;
    }

    /**
     * Offers (with their messages and ratings) and reports that involve demo data: a real user may have asked for
     * a demo book, or a demo user for a real one (demo/offers.php). Those rows point to demo data and must go first.
     *
     * @param  Collection<int, int>  $userIds
     * @param  Collection<int, int>  $bookIds
     */
    private function deleteOffersAndReports(Collection $userIds, Collection $bookIds): void
    {
        $offerIds = Offer::whereIn('requester_id', $userIds)
            ->orWhereIn('book_requested_id', $bookIds)
            ->orWhereIn('book_offered_id', $bookIds)
            ->pluck('id');

        UserReport::whereIn('reporter_user_id', $userIds)
            ->orWhereIn('reported_user_id', $userIds)
            ->orWhereIn('offer_id', $offerIds)
            ->delete();
        // A demo admin may have resolved a real report: keep the report, forget who resolved it
        UserReport::whereIn('resolved_by', $userIds)->update(['resolved_by' => null]);

        $this->releaseRealBooks($offerIds, $bookIds);

        // A real user's notifications about these offers (e.g. a demo user asked for their book): they would point to nothing
        DB::table('notifications')
            ->whereRaw("data::jsonb #>> '{link,resource}' = 'offer'")
            ->whereIn(DB::raw("(data::jsonb #>> '{link,id}')::bigint"), $offerIds)
            ->delete();

        Offer::whereIn('id', $offerIds)->delete();

        // A demo user's message left in a real conversation: keep it as a system message
        DB::table('messages')->whereIn('user_sender_id', $userIds)->update(['user_sender_id' => null]);
    }

    /**
     * A real user's book that a demo offer left locked (offered in an open one) or reserved (in an accepted one)
     * goes back to available: once the offer is gone, nothing else would ever free it.
     *
     * @param  Collection<int, int>  $offerIds
     * @param  Collection<int, int>  $demoBookIds
     */
    private function releaseRealBooks(Collection $offerIds, Collection $demoBookIds): void
    {
        $offers = Offer::whereIn('id', $offerIds);

        $offeredInOpen = (clone $offers)->withStatus(Offer::OPEN_STATUSES)->whereNotNull('book_offered_id')->pluck('book_offered_id');
        $inAccepted = (clone $offers)->withStatus(['accepted'])->get(['book_requested_id', 'book_offered_id'])
            ->flatMap(fn (Offer $offer) => [$offer->book_requested_id, $offer->book_offered_id])
            ->filter();

        $stillOffered = Offer::whereNotIn('id', $offerIds)->withStatus(Offer::OPEN_STATUSES)->whereNotNull('book_offered_id')->pluck('book_offered_id');

        Book::whereIn('id', $offeredInOpen->diff($stillOffered))->whereNotIn('id', $demoBookIds)->where('status', 'locked')->update(['status' => 'available']);
        Book::whereIn('id', $inAccepted)->whereNotIn('id', $demoBookIds)->where('status', 'reserved')->update(['status' => 'available']);
    }
}
