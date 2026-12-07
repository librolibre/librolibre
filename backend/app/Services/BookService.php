<?php

namespace App\Services;

use App\Exceptions\BusinessRuleException;
use App\Models\BindingType;
use App\Models\Book;
use App\Models\BookCondition;
use App\Models\Category;
use App\Models\Defect;
use App\Models\Language;
use App\Models\User;
use App\Notifications\BookHidden;
use App\Notifications\BookRestored;
use Illuminate\Support\Facades\DB;

/**
 * A book's lifecycle: publish it (#39), edit, pause, resume and withdraw it (#45), and an admin hides
 * and restores it (#53).
 * Every status rule lives here, so the controllers only authorise (BookPolicy) and answer.
 * Sprint 4 adds here what offers need (for example, cancelling the pending offers of a withdrawn book).
 *
 *     available ──pause──▶ paused ──resume──▶ available
 *     any but reserved, delivered, withdrawn ──withdraw──▶ withdrawn (final: the row stays)
 *     available, locked, paused, reserved (confirmed) ──hide──▶ hidden ──restore──▶ available   (admin)
 *
 * Laravel injects it into the controllers by type-hint (no constructor needed).
 */
class BookService
{
    /** The book left the library (withdrawn) or was handed over in a trade (delivered): nothing changes any more. */
    private const FINAL_STATUSES = ['withdrawn', 'delivered'];

    /** The columns BookInput fills. user_id and status are never taken from the request. */
    private const COLUMNS = [
        'isbn', 'title', 'author', 'publisher', 'publication_year', 'publication_place',
        'edition_name', 'page_count', 'dimensions', 'weight', 'cover_url', 'notes', 'is_donation',
    ];

    /** What CatalogBookResource needs (the Book shape of the contract). */
    private const RELATIONS = ['categories', 'defects', 'language', 'bindingType', 'condition', 'photos', 'user.languages'];

    /**
     * Publishes a book (#39). It starts as available (the database default).
     *
     * @param  array<string, mixed>  $data  validated BookInput (StoreBookRequest)
     */
    public function create(User $owner, array $data): Book
    {
        // One transaction: if the categories or defects fail, there is no half-created book left behind
        $book = DB::transaction(function () use ($owner, $data) {
            // Through the relation, so the owner is always the logged-in user
            $book = $owner->books()->create($this->columns($data));
            $this->syncLists($book, $data);

            return $book;
        });

        // fresh(): reads the row again, so status and created_at come from the database
        return $book->fresh(self::RELATIONS);
    }

    /**
     * Edits a book (#45). PUT replaces the whole record: a field left out is cleared,
     * and the categories and defects sent are the new lists. The status doesn't change.
     *
     * @param  array<string, mixed>  $data  validated BookInput (UpdateBookRequest)
     *
     * @throws BusinessRuleException INVALID_STATUS when the book is withdrawn or delivered
     */
    public function update(Book $book, array $data): Book
    {
        if (in_array($book->status, self::FINAL_STATUSES, true)) {
            throw new BusinessRuleException('INVALID_STATUS', 'No se puede editar un libro retirado o entregado.');
        }

        DB::transaction(function () use ($book, $data) {
            $book->update($this->columns($data));
            $this->syncLists($book, $data);
        });

        return $book->fresh(self::RELATIONS);
    }

    /**
     * Pauses an available book: it leaves the catalogue until it is resumed (RF-12).
     *
     * @throws BusinessRuleException INVALID_STATUS when the book is not available
     */
    public function pause(Book $book): Book
    {
        $this->changeStatus($book, 'paused', function (string $status): void {
            if ($status !== 'available') {
                throw new BusinessRuleException('INVALID_STATUS', 'Solo se puede pausar un libro disponible.');
            }
        });

        return $book->fresh(self::RELATIONS);
    }

    /**
     * Resumes a paused book: it is available again. A hidden book is not resumed: only an admin restores it (#53).
     *
     * @throws BusinessRuleException INVALID_STATUS when the book is not paused
     */
    public function resume(Book $book): Book
    {
        $this->changeStatus($book, 'available', function (string $status): void {
            if ($status !== 'paused') {
                throw new BusinessRuleException('INVALID_STATUS', 'Solo se puede reactivar un libro pausado.');
            }
        });

        return $book->fresh(self::RELATIONS);
    }

    /**
     * Withdraws a book (DELETE /books/{book}). The row is NOT deleted: offers and chats point to it.
     *
     * @throws BusinessRuleException BOOK_RESERVED when it is promised in an accepted trade,
     *                               INVALID_STATUS when it is already withdrawn or delivered
     */
    public function withdraw(Book $book): void
    {
        $this->changeStatus($book, 'withdrawn', function (string $status): void {
            if ($status === 'reserved') {
                throw new BusinessRuleException('BOOK_RESERVED', 'No se puede retirar un libro reservado en un intercambio aceptado.');
            }

            if (in_array($status, self::FINAL_STATUSES, true)) {
                throw new BusinessRuleException('INVALID_STATUS', 'Este libro ya está retirado o entregado.');
            }
        });
    }

    /**
     * An admin hides a book (#53, RN-18): it leaves the catalogue and the public detail page, the action is
     * recorded in admin_actions and the owner is notified with the reason.
     *
     * @param  bool  $confirmCancellation  the admin was warned that hiding a reserved book cancels its exchange (CU-19, 4b)
     *
     * @throws BusinessRuleException BOOK_RESERVED when it is reserved and the cancellation wasn't confirmed,
     *                               INVALID_STATUS when it is already hidden, withdrawn or delivered
     */
    public function hide(Book $book, User $admin, string $reason, bool $confirmCancellation = false): Book
    {
        $this->changeStatus(
            $book,
            'hidden',
            function (string $status) use ($confirmCancellation): void {
                if ($status === 'reserved' && ! $confirmCancellation) {
                    throw new BusinessRuleException(
                        'BOOK_RESERVED',
                        'El libro está reservado en un intercambio aceptado: confirma que se cancelará para ocultarlo.',
                    );
                }

                if (in_array($status, ['hidden', ...self::FINAL_STATUSES], true)) {
                    throw new BusinessRuleException('INVALID_STATUS', 'Este libro ya está oculto, retirado o entregado.');
                }
            },
            function () use ($book, $admin, $reason): void {
                // Sprint 4 (#55 onwards): cancel the book's ongoing offers here, and the accepted exchange
                // of a reserved book, notifying the other side (RN-18)
                $this->recordAdminAction($admin, 'hide_book', $book, $reason);
                $book->user->notify(new BookHidden($book, $reason));
            },
        );

        return $book->fresh(self::RELATIONS);
    }

    /**
     * An admin restores a hidden book (#53): it is available again, whatever it was before being hidden.
     *
     * @throws BusinessRuleException INVALID_STATUS when the book is not hidden
     */
    public function restore(Book $book, User $admin): Book
    {
        $this->changeStatus(
            $book,
            'available',
            function (string $status): void {
                if ($status !== 'hidden') {
                    throw new BusinessRuleException('INVALID_STATUS', 'Solo se puede restaurar un libro oculto.');
                }
            },
            function () use ($book, $admin): void {
                $this->recordAdminAction($admin, 'restore_book', $book);
                $book->user->notify(new BookRestored($book));
            },
        );

        return $book->fresh(self::RELATIONS);
    }

    /**
     * Checks the current status and saves the new one in a transaction, with the row locked:
     * an offer accepted at the same moment can't change the status between the check and the save.
     *
     * @param  callable(string): void  $check  throws BusinessRuleException when the change is not allowed
     * @param  (callable(): void)|null  $after  what else the change does (admin_actions, notifications), in the
     *                                          same transaction: if it fails, the status isn't changed either
     */
    private function changeStatus(Book $book, string $newStatus, callable $check, ?callable $after = null): void
    {
        DB::transaction(function () use ($book, $newStatus, $check, $after) {
            $check(Book::whereKey($book->id)->lockForUpdate()->value('status'));

            // status is not fillable: forceFill, because it is our code that sets it
            $book->forceFill(['status' => $newStatus])->save();

            if ($after !== null) {
                $after();
            }
        });
    }

    // Before #53 (no $after)
    // /**
    //  * Checks the current status and saves the new one in a transaction, with the row locked:
    //  * an offer accepted at the same moment can't change the status between the check and the save.
    //  *
    //  * @param  callable(string): void  $check  throws BusinessRuleException when the change is not allowed
    //  */
    // private function changeStatus(Book $book, string $newStatus, callable $check): void
    // {
    //     DB::transaction(function () use ($book, $newStatus, $check) {
    //         $check(Book::whereKey($book->id)->lockForUpdate()->value('status'));
    //
    //         // status is not fillable: forceFill, because it is our code that sets it
    //         $book->forceFill(['status' => $newStatus])->save();
    //     });
    // }

    /** Who did what to which book, and why (admin_actions, like suspending an account in AccountService). */
    private function recordAdminAction(User $admin, string $action, Book $book, ?string $reason = null): void
    {
        $admin->adminActions()->create([
            'action' => $action,
            'target_type' => 'book',
            'target_id' => $book->id,
            'reason' => $reason,
        ]);
    }

    /**
     * BookInput → books columns. Every column is set (null when left out), so PUT clears what isn't sent.
     * The request sends codes; the table stores ids. The FormRequest already checked the codes exist.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function columns(array $data): array
    {
        $columns = [];

        foreach (self::COLUMNS as $column) {
            $columns[$column] = $data[$column] ?? null;
        }

        // El boolean de la validación también acepta 1, 0, "1" y "0". Con PDO::ATTR_EMULATE_PREPARES el valor
        // va escrito en el SQL, y PostgreSQL no acepta un número en una columna boolean (daba 500) - Laurence
        $columns['is_donation'] = (bool) $data['is_donation'];

        return [
            ...$columns,
            'language_id' => Language::where('code', $data['language'])->value('id'),
            'binding_type_id' => BindingType::where('code', $data['binding_type'])->value('id'),
            'condition_id' => BookCondition::where('code', $data['condition'])->value('id'),
        ];
    }

    /**
     * Replaces the book's categories and defects with the ones sent. Defects are optional: none sent, none kept.
     *
     * @param  array<string, mixed>  $data
     */
    private function syncLists(Book $book, array $data): void
    {
        $book->categories()->sync(Category::whereIn('code', $data['categories'])->pluck('id'));
        $book->defects()->sync(Defect::whereIn('code', $data['defects'] ?? [])->pluck('id'));
    }
}
