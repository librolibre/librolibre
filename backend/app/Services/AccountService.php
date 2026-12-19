<?php

namespace App\Services;

use App\Exceptions\BusinessRuleException;
use App\Models\AdminAction;
use App\Models\Block;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * An account's lifecycle: delete it now (#29); suspend and reactivate it later (#36).
 * The steps they share live here once, as private methods; cancelling their exchanges is OfferService's (#182).
 * Laravel injects it into the controllers by type-hint.
 */
class AccountService
{
    public function __construct(
        private readonly OfferService $offers,
    ) {}

    /**
     * Anonymises the account instead of removing the row, because other users' exchanges,
     * messages and ratings still point to it (#29, RN-16).
     */
    public function delete(User $user): void
    {
        // 1. Remember the photo path before anything changes (anonymise() clears it)
        $photoPath = $user->photo_path;

        // 2. Inside DB::transaction: cancel their exchanges, anonymise, withdraw books, remove blocks, revoke tokens
        DB::transaction(function () use ($user) {
            $this->offers->cancelOngoing($user);
            $this->anonymise($user);
            $this->withdrawBooks($user);
            $this->removeBlocks($user);
            $this->revokeTokens($user);
        });

        // 3. After the transaction: delete the photo file from the photos disk
        $disk = config('filesystems.photos_disk');

        if ($photoPath !== null) {
            Storage::disk($disk)->delete($photoPath);
        }
    }

    /**
     * Suspends the account (#36, RN-17): the user can no longer log in or use the API, and their ongoing
     * exchanges are cancelled. Their books disappear while they are suspended (only active owners' are shown).
     * The admin and the reason are recorded in admin_actions.
     *
     * @param  User  $user  the user being suspended (from the URL)
     * @param  User  $admin  the admin doing it (the logged-in user)
     *
     * @throws BusinessRuleException ADMIN_PROTECTED when the target is the admin themselves or another admin (RN-19),
     *                               INVALID_STATUS when the account is not active (already suspended or deleted)
     */
    public function suspend(User $user, User $admin, string $reason): void
    {
        if ($user->is($admin)) {
            throw new BusinessRuleException('ADMIN_PROTECTED', 'No puedes suspender tu propia cuenta.');
        }

        if ($user->isAdmin()) {
            throw new BusinessRuleException('ADMIN_PROTECTED', 'No se puede suspender a un administrador.');
        }

        if ($user->status !== 'active') {
            throw new BusinessRuleException('INVALID_STATUS', 'Esta cuenta no está activa.');
        }

        DB::transaction(function () use ($user, $admin, $reason) {
            $this->closeAccess($user);

            $admin->adminActions()->create([
                'action' => 'suspend_user',
                'target_type' => 'user',
                'target_id' => $user->id,
                'reason' => $reason,
            ]);
        });
    }

    /**
     * RN-26: the third strike suspends the account by itself, with the same effects as suspend(). Nobody did it, so the
     * row in admin_actions has no admin. Called by ReportService, inside its transaction.
     */
    public function suspendAutomatically(User $user): void
    {
        DB::transaction(function () use ($user) {
            $this->closeAccess($user);

            AdminAction::create([
                'action' => 'auto_suspend',
                'target_type' => 'user',
                'target_id' => $user->id,
                'reason' => User::MAX_STRIKES.' strikes por denuncias válidas.',
            ]);
        });
    }

    /**
     * Reactivates a suspended account (#36, RN-26): it becomes active with 0 strikes.
     * Not the exact reverse of suspend(): the strikes start again from 0 (otherwise the next report
     * would suspend them again), and the tokens are not restored (the user logs in again with Google).
     * The history (reports, admin_actions) is kept.
     *
     * @param  User  $user  the user being reactivated (from the URL)
     * @param  User  $admin  the admin doing it (the logged-in user)
     *
     * @throws BusinessRuleException INVALID_STATUS when the account is not suspended
     */
    public function reactivate(User $user, User $admin, string $reason): void
    {
        // Only a suspended account: "not active" would let a deleted (anonymised) account come back (#29).
        // No admin rule is needed: an admin can never be suspended.
        if ($user->status !== 'suspended') {
            throw new BusinessRuleException('INVALID_STATUS', 'Esta cuenta no está suspendida.');
        }

        DB::transaction(function () use ($user, $admin, $reason) {
            $user->status = 'active';
            $user->strikes = 0;
            $user->save();

            $admin->adminActions()->create([
                'action' => 'reactivate_user',
                'target_type' => 'user',
                'target_id' => $user->id,
                'reason' => $reason,
            ]);
        });
    }

    /**
     * Replaces email, google_id and username with values that identify nobody and stay unique,
     * clears the personal fields and the languages, and sets the status to deleted.
     */
    private function anonymise(User $user): void
    {
        $user->status = 'deleted';
        $user->google_id = 'deleted-'.$user->id;
        $user->email = 'deleted-'.$user->id.'@librolibre.invalid';
        $user->username = 'usuario-eliminado-'.$user->id;

        $nullFields = [
            'description', 'postal_code', 'latitude',
            'longitude', 'photo_path',
        ];

        foreach ($nullFields as $field) {
            $user->{$field} = null;
        }

        $user->languages()->detach();
        $user->save();
    }

    /** Every book except the delivered and the already withdrawn ones becomes withdrawn. */
    private function withdrawBooks(User $user): void
    {
        $user->books()
            ->whereNotIn('status', ['delivered', 'withdrawn'])
            ->update(['status' => 'withdrawn']);
    }

    /** Removes the blocks in both directions: the ones the user made and the ones against them. */
    private function removeBlocks(User $user): void
    {
        $user->blockedUsers()->detach();
        Block::where('user_blocked_id', $user->id)->delete();
    }

    /** What suspending does to the account, whoever decides it (RN-17). */
    private function closeAccess(User $user): void
    {
        $this->offers->cancelOngoing($user);

        $user->status = 'suspended';
        $user->save();

        $this->revokeTokens($user);
    }

    /** Deletes all the user's tokens, not only the current one (logout only deletes that one). */
    private function revokeTokens(User $user): void
    {
        $user->tokens()->delete();
    }
}
