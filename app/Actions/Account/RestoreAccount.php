<?php

declare(strict_types=1);

namespace App\Actions\Account;

use App\Enums\SecurityEvent;
use App\Models\User;
use App\Notifications\SecurityNotice;
use Illuminate\Support\Str;

/**
 * Unlocks an account when its learner signs in with the right password inside
 * the deletion window. Nothing was deleted before the purge, so there is no
 * data to rebuild.
 */
final class RestoreAccount
{
    public function handle(User $user): bool
    {
        if (! $user->isPendingDeletion()) {
            return false;
        }

        $user->forceFill([
            'deletion_requested_at' => null,
            'remember_token' => Str::random(60),
        ])->save();

        $user->notify(new SecurityNotice(SecurityEvent::AccountRestored));

        return true;
    }
}
