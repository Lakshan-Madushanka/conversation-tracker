<?php

declare(strict_types=1);

namespace App\Actions\Account;

use App\Models\User;
use App\Support\TwoFactorAuthentication;

/**
 * Starts a two-factor setup by storing a fresh secret that is not yet enabled.
 *
 * Only a pending secret is written; confirming the first code is what changes
 * the account's sign-in behaviour. Any earlier pending secret or stale code
 * state is discarded, so "Begin setup" always starts from a clean slate.
 */
final readonly class BeginTwoFactorSetup
{
    public function __construct(
        private TwoFactorAuthentication $twoFactor,
    ) {}

    public function handle(User $user): void
    {
        $user->forceFill([
            'two_factor_secret' => $this->twoFactor->generateSecret(),
            'two_factor_confirmed_at' => null,
            'two_factor_recovery_codes' => null,
            'two_factor_last_used_at' => null,
        ])->save();
    }
}
