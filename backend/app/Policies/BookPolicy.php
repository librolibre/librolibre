<?php

namespace App\Policies;

use App\Models\Book;
use App\Models\User;
use Illuminate\Auth\Access\Response;

/**
 * Who can change a book. Laravel finds it by name (App\Models\Book → App\Policies\BookPolicy).
 * Use it with Gate::authorize('update', $book): it throws the 403 with this message.
 */
class BookPolicy
{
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
