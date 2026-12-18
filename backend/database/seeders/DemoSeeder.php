<?php

namespace Database\Seeders;

use App\Exceptions\BusinessRuleException;
use App\Models\BindingType;
use App\Models\Book;
use App\Models\BookCondition;
use App\Models\Category;
use App\Models\Defect;
use App\Models\Language;
use App\Models\Offer;
use App\Models\OfferStatus;
use App\Models\Profile;
use App\Models\Rating;
use App\Models\User;
use App\Services\OfferService;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Http\File;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Demo data (#14): ~20 users and ~130 real books, so the front end and the demo have something to show.
 * Run by hand, never automatically: `php artisan db:seed --class=DemoSeeder`.
 *
 * It goes into the shared database, so every demo row is marked and never touches real users:
 * - email "<slug>@demo.librolibre.test" (.test is a reserved domain) and google_id "demo-<slug>"
 *   (no real Google account can have it, so nobody logs in as a demo user by accident);
 * - safe to run again: it updates the demo rows instead of duplicating them;
 * - `php artisan demo:clear` removes all of it; `php artisan demo:token <email>` gives a token for a demo user.
 *
 * The data lives in database/seeders/demo/users.php, books.php and offers.php (trades, donations and ratings).
 */
class DemoSeeder extends Seeder
{
    public const EMAIL_DOMAIN = 'demo.librolibre.test';

    public const GOOGLE_ID_PREFIX = 'demo-';

    public const PHOTOS_FOLDER = 'profile-photos/demo';

    public function run(): void
    {
        $this->call([
            ProfileSeeder::class,
            LanguageSeeder::class,
            CategorySeeder::class,
            DefectSeeder::class,
            BindingTypeSeeder::class,
            BookConditionSeeder::class,
            OfferStatusSeeder::class,
        ]);

        $users = require database_path('seeders/demo/users.php');
        $books = require database_path('seeders/demo/books.php');
        $offers = require database_path('seeders/demo/offers.php');

        DB::transaction(function () use ($users, $books, $offers) {
            $demoUsers = $this->seedUsers($users);
            $this->seedSuspensions($users, $demoUsers);
            $this->seedBlocks($demoUsers);
            $this->seedBooks($books, $demoUsers);
            $this->seedOffers($offers, $demoUsers);
        });
    }

    /**
     * @param  array<int, array<string, mixed>>  $users
     * @return array<string, User> demo users by slug
     */
    private function seedUsers(array $users): array
    {
        $profileIds = Profile::pluck('id', 'code');
        $languageIds = Language::pluck('id', 'code');
        $demoUsers = [];

        foreach ($users as $data) {
            $user = User::firstOrNew(['email' => $data['slug'].'@'.self::EMAIL_DOMAIN]);

            $user->fill([
                'username' => $data['username'],
                'google_id' => self::GOOGLE_ID_PREFIX.$data['slug'],
                'description' => $data['description'],
                'postal_code' => $data['postal_code'],
                'latitude' => $data['latitude'],
                'longitude' => $data['longitude'],
                'privacy_accepted_at' => $user->privacy_accepted_at ?? now(),
            ]);
            $user->profile_id = $profileIds[$data['role'] ?? 'user'];
            $user->status = $data['status'] ?? 'active';
            $user->strikes = $data['strikes'] ?? 0;
            $user->photo_path = $this->storePhoto($data['slug']);
            $user->save();

            $user->languages()->sync($languageIds->only($data['languages'])->values());

            $demoUsers[$data['slug']] = $user;
        }

        return $demoUsers;
    }

    // Copia el avatar al disco de fotos; nombre fijo para no duplicarlo - Laurence
    private function storePhoto(string $slug): ?string
    {
        $source = database_path("seeders/demo/photos/{$slug}.png");

        if (! is_file($source)) {
            return null;
        }

        return Storage::disk(config('filesystems.photos_disk'))
            ->putFileAs(self::PHOTOS_FOLDER, new File($source), "{$slug}.png");
    }

    /**
     * The suspended demo users get the admin_actions row an admin would have left (#36).
     *
     * @param  array<int, array<string, mixed>>  $users
     * @param  array<string, User>  $demoUsers
     */
    private function seedSuspensions(array $users, array $demoUsers): void
    {
        $admin = $demoUsers['laura'];

        foreach ($users as $data) {
            if (($data['status'] ?? 'active') !== 'suspended') {
                continue;
            }

            $admin->adminActions()->firstOrCreate(
                ['action' => 'suspend_user', 'target_type' => 'user', 'target_id' => $demoUsers[$data['slug']]->id],
                ['reason' => $data['suspension_reason']],
            );
        }
    }

    /**
     * A few blocks, so the front end can try them (#73): the blocked user gets 404 on the blocker's profile.
     *
     * @param  array<string, User>  $demoUsers
     */
    private function seedBlocks(array $demoUsers): void
    {
        $blocks = [
            'ane' => 'sergio',
            'mikel' => 'lucia',
            'nerea' => 'jon',
        ];

        foreach ($blocks as $blocker => $blocked) {
            $demoUsers[$blocker]->blockedUsers()->syncWithoutDetaching([$demoUsers[$blocked]->id]);
        }
    }

    /**
     * @param  array<int, array<string, mixed>>  $books
     * @param  array<string, User>  $demoUsers
     */
    private function seedBooks(array $books, array $demoUsers): void
    {
        $languageIds = Language::pluck('id', 'code');
        $categoryIds = Category::pluck('id', 'code');
        $bindingTypeIds = BindingType::pluck('id', 'code');
        $conditionIds = BookCondition::pluck('id', 'code');
        $defectIds = Defect::pluck('id', 'code');

        foreach ($books as $data) {
            $owner = $demoUsers[$data['owner']];

            // The same owner and title is the same book (the ISBN can be null)
            $book = Book::where('user_id', $owner->id)->where('title', $data['title'])->first() ?? new Book;

            $book->fill([
                'title' => $data['title'],
                'author' => $data['author'],
                'isbn' => $data['isbn'],
                'language_id' => $languageIds[$data['language']],
                'publisher' => $data['publisher'],
                'publication_year' => $data['publication_year'],
                'page_count' => $data['page_count'],
                'cover_url' => $data['cover_url'],
                'binding_type_id' => $bindingTypeIds[$data['binding_type']],
                'condition_id' => $conditionIds[$data['condition']],
                'is_donation' => $data['is_donation'],
            ]);
            $book->user_id = $owner->id;
            // $book->status = $data['status'];
            // Un libro que ya está en una solicitud conserva el estado que le dio (bloqueado, reservado, entregado) - Laurence
            if (! $book->exists || ! $this->isInAnOffer($book)) {
                $book->status = $data['status'];
            }
            $book->save();

            $book->categories()->sync($categoryIds->only($data['categories'])->values());
            $book->defects()->sync($defectIds->only($data['defects'] ?? [])->values());
        }
    }

    private function isInAnOffer(Book $book): bool
    {
        return Offer::where('book_requested_id', $book->id)->orWhere('book_offered_id', $book->id)->exists();
    }

    /**
     * Trades, donations and ratings in every status (demo/offers.php), made with OfferService as the API would.
     * Only the first time: running the seeder again keeps them, and whatever the front end has done with them.
     *
     * @param  array<int, array<string, mixed>>  $offers
     * @param  array<string, User>  $demoUsers
     */
    private function seedOffers(array $offers, array $demoUsers): void
    {
        if (Offer::whereIn('requester_id', collect($demoUsers)->pluck('id'))->exists()) {
            return;
        }

        $service = app(OfferService::class);
        $today = now()->toImmutable();

        foreach ($offers as $data) {
            $requester = $demoUsers[$data['requester']];
            $requested = $this->requestedBook($data['book'], $demoUsers);

            if ($requested === null) {
                continue;
            }

            $offered = $data['offered'] === null ? null : $this->bookOf($requester, $data['offered']);
            $owner = $requested->user;
            $day = $data['days_ago'];

            try {
                $offer = $this->on($today->subDays($day), fn () => $service->create($requester, [
                    'type' => $offered === null ? 'donation' : 'trade',
                    'requested_book_id' => $requested->id,
                    'offered_book_id' => $offered?->id,
                    'message' => $data['message'],
                ]));
            } catch (BusinessRuleException $e) {
                // Only a real user's book can be in a state we don't control: skip it, never stop the seeder
                if ($data['book'][0] !== 'real') {
                    throw $e;
                }
                $this->command?->warn("Solicitud de prueba omitida («{$requested->title}»): {$e->getMessage()}");

                continue;
            }

            $then = $data['then'] ?? null;
            $next = $today->subDays($day - 1);

            match (true) {
                $then === null => null,
                $then === 'accept', $then === 'complete' => $this->on($next, fn () => $service->accept($offer->fresh(), $owner)),
                $then === 'reject' => $this->on($next, fn () => $service->reject($offer->fresh(), $owner)),
                $then === 'cancel' => $this->on($next, fn () => $service->cancel($offer->fresh())),
                $then === 'expire' => $service->expire($offer->fresh()),
                is_array($then) => $this->on($next, fn () => $service->counteroffer($offer->fresh(), $this->bookOf($requester, $then[1])->id)),
                default => throw new \InvalidArgumentException('demo/offers.php: "then" desconocido: '.json_encode($then)),
            };

            if (! empty($data['requester_confirmed'])) {
                $this->on($today->subDays($day - 2), fn () => $offer->forceFill(['requester_confirmed_at' => now()])->save());
            }

            if ($then === 'complete') {
                $this->on($today->subDays($day - 2), fn () => $this->complete($offer->fresh()));
                $this->on($today->subDays($day - 3), fn () => $this->rate($offer, $data['ratings'] ?? []));
            }
        }
    }

    /**
     * Both parties confirmed the delivery. Done by hand because confirm-delivery is still a stub (#63):
     * when it is built, this should call it instead.
     */
    private function complete(Offer $offer): void
    {
        $offer->forceFill([
            'offer_status_id' => OfferStatus::where('code', 'completed')->value('id'),
            'requester_confirmed_at' => now(),
            'owner_confirmed_at' => now(),
        ])->save();

        Book::whereKey(array_filter([$offer->book_requested_id, $offer->book_offered_id]))->update(['status' => 'delivered']);

        $offer->messages()->create(['type' => 'completed']);
    }

    /** @param  array<int, array{by: string, score: int, comment: string|null}>  $ratings */
    private function rate(Offer $offer, array $ratings): void
    {
        $owner = $offer->requestedBook->user_id;

        foreach ($ratings as $data) {
            [$rater, $rated] = $data['by'] === 'requester' ? [$offer->requester_id, $owner] : [$owner, $offer->requester_id];

            $rating = new Rating(['score' => $data['score'], 'comment' => $data['comment']]);
            $rating->forceFill(['offer_id' => $offer->id, 'user_rater_id' => $rater, 'user_rated_id' => $rated])->save();
        }
    }

    /**
     * ['real', title] is a real user's book (null if there is none, e.g. in a local database); otherwise
     * [owner slug, title] is a demo book.
     *
     * @param  array{0: string, 1: string}  $book
     * @param  array<string, User>  $demoUsers
     */
    private function requestedBook(array $book, array $demoUsers): ?Book
    {
        [$owner, $title] = $book;

        if ($owner === 'real') {
            return Book::with('user')->where('title', $title)
                ->whereRelation('user', 'email', 'not like', '%@'.self::EMAIL_DOMAIN)
                ->orderBy('id')->first();
        }

        return $this->bookOf($demoUsers[$owner], $title)->load('user');
    }

    private function bookOf(User $owner, string $title): Book
    {
        return Book::where('user_id', $owner->id)->where('title', $title)->firstOrFail();
    }

    /**
     * Runs $callback as if it were $moment, so every timestamp (offer, cards, notifications, ratings)
     * looks like it happened then.
     *
     * @template T
     *
     * @param  callable(): T  $callback
     * @return T
     */
    private function on(CarbonImmutable $moment, callable $callback): mixed
    {
        $previous = Carbon::getTestNow();
        Carbon::setTestNow($moment);

        try {
            return $callback();
        } finally {
            Carbon::setTestNow($previous);
        }
    }
}
