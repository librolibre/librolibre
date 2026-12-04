<?php

namespace App\Http\Requests;

use Illuminate\Support\Facades\Gate;
use Override;

/**
 * PUT /books/{book} (#45): the same body and rules as POST /books (BookInput), only for the book's owner.
 */
class UpdateBookRequest extends StoreBookRequest
{
    /**
     * Only the owner (BookPolicy). authorize() runs before the rules: a stranger gets 403, never 422.
     * The book already exists here: route model binding answered 404 before this.
     */
    #[Override]
    public function authorize(): bool
    {
        // Throws the policy's 403, with its message
        Gate::authorize('update', $this->route('book'));

        return true;
    }
}
