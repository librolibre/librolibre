<?php

namespace App\Policies;

use App\Models\Book;
use App\Models\User;
use Illuminate\Auth\Access\Response;

/**
 * Who can see and change a book. Laravel finds it by name (App\Models\Book → App\Policies\BookPolicy).
 * Use it with Gate::authorize('view' | 'update', $book): it throws the 404 or 403 with its message.
 */
class BookPolicy
{
    /**
     * See a book's detail page (GET /books/{book}, #49). $user is null for a visitor.
     * When it is not visible the answer is 404, not 403: a stranger doesn't learn the book exists.
     */
    public function view(?User $user, Book $book): Response
    {
        // The owner always sees their own book, whatever its status
        if ($user !== null && $book->user_id === $user->id) {
            return Response::allow();
        }

        $notVisible = in_array($book->status, ['hidden', 'withdrawn'], true)
            // Suspended or deleted owners' books are not shown, as in the catalogue
            || $book->user->status !== 'active'
            // The owner has blocked me: as with their profile (#73)
            || ($user !== null && $book->user->blockedUsers()->whereKey($user->id)->exists());

        return $notVisible
            ? Response::denyAsNotFound('El recurso no existe o no es visible para el usuario.')
            : Response::allow();
    }

    /**
     * Edit, pause, resume or withdraw a book: only its owner (RF-12).
     * Whether the book's status allows it is a different question, answered by BookService (409).
     */
    public function update(User $user, Book $book): Response
    {
        return $book->user_id === $user->id
            ? Response::allow()
            : Response::deny('El usuario no tiene permiso para esta acción.');
    }
}
