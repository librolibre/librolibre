<?php

namespace App\Services;

use App\Exceptions\BusinessRuleException;
use App\Models\Block;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Blocking and unblocking (#73, RF-32). What a block hides or forbids is checked where it happens: UserPolicy,
 * BookPolicy, the catalogue, OfferService and ChatService.
 */
class BlockService
{
    public function __construct(
        private readonly OfferService $offers,
    ) {}

    /**
     * Blocks $other and cancels the open requests between the two (RN-15). All or nothing.
     *
     * @throws BusinessRuleException ALREADY_BLOCKED
     */
    public function block(User $user, User $other): void
    {
        DB::transaction(function () use ($user, $other) {
            // The unique index decides, so two clicks at once can't both get through
            $inserted = Block::query()->insertOrIgnore([
                'user_blocker_id' => $user->id,
                'user_blocked_id' => $other->id,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            if ($inserted === 0) {
                throw new BusinessRuleException('ALREADY_BLOCKED', 'Ya has bloqueado a este usuario.');
            }

            $this->offers->cancelOpenBetween($user, $other);
        });
    }

    /** Whether there was a block to remove. The cancelled requests stay cancelled. */
    public function unblock(User $user, int $otherId): bool
    {
        return $user->blockedUsers()->detach($otherId) > 0;
    }
}
