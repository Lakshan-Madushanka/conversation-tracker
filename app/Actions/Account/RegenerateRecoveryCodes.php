<?php

declare(strict_types=1);

namespace App\Actions\Account;

use App\Enums\SecurityEvent;
use App\Models\User;
use App\Notifications\SecurityNotice;
use App\Support\TwoFactorAuthentication;

/**
 * Replaces every recovery code with a new set, shown once.
 *
 * Only the hashes are stored, so the previous plaintext codes are gone for
 * good and stop working immediately.
 */
final readonly class RegenerateRecoveryCodes
{
    public function __construct(
        private TwoFactorAuthentication $twoFactor,
    ) {}

    /**
     * @return list<string> the new plaintext codes, shown exactly once
     */
    public function handle(User $user): array
    {
        $codes = $this->twoFactor->generateRecoveryCodes();

        $user->forceFill([
            'two_factor_recovery_codes' => array_map(
                $this->twoFactor->hashRecoveryCode(...),
                $codes,
            ),
        ])->save();

        $user->notify(new SecurityNotice(SecurityEvent::TwoFactorRecoveryCodesRegenerated));

        return $codes;
    }
}
