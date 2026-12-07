<?php

declare(strict_types=1);

namespace App\Actions\Account;

use App\Enums\SecurityEvent;
use App\Models\User;
use App\Notifications\SecurityNotice;

/**
 * Turns two-factor authentication off once its code has been checked.
 *
 * All four columns are cleared in one save: the secret, the confirmed moment,
 * the recovery hashes and the replay guard. The next password sign-in then
 * completes without a challenge.
 */
final readonly class DisableTwoFactor
{
    public function handle(User $user): void
    {
        $user->forceFill([
            'two_factor_secret' => null,
            'two_factor_confirmed_at' => null,
            'two_factor_recovery_codes' => null,
            'two_factor_last_used_at' => null,
        ])->save();

        $user->notify(new SecurityNotice(SecurityEvent::TwoFactorDisabled));
    }
}
