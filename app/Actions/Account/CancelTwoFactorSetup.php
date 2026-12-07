<?php

declare(strict_types=1);

namespace App\Actions\Account;

use App\Models\User;

/**
 * Abandons a setup that was started but never confirmed.
 *
 * The account was never protected by the pending secret, so clearing it leaves
 * sign-in exactly as it was.
 */
final readonly class CancelTwoFactorSetup
{
    public function handle(User $user): void
    {
        $user->forceFill([
            'two_factor_secret' => null,
            'two_factor_last_used_at' => null,
        ])->save();
    }
}
