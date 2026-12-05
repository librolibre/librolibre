<?php

namespace App\Policies;

use App\Models\User;
use Illuminate\Auth\Access\Response;

/**
 * Who can see another user's public pages: the profile (#27) and their ratings (#49).
 * Laravel finds it by name (App\Models\User → App\Policies\UserPolicy).
 */
class UserPolicy
{
    /**
     * $viewer is the logged-in user, or null for a visitor (auth.optional).
     * When it is not visible the answer is 404, as if the user didn't exist.
     */
    public function view(?User $viewer, User $user): Response
    {
        $notVisible =
            // Deleted accounts are anonymised, not removed (#29): hide them as if they did not exist
            $user->status === 'deleted'
            // Whoever this user has blocked cannot see their pages (#73); a visitor cannot be blocked
            || ($viewer !== null && $user->blockedUsers()->whereKey($viewer->id)->exists());

        return $notVisible
            ? Response::denyAsNotFound('El recurso no existe o no es visible para el usuario.')
            : Response::allow();
    }
}
