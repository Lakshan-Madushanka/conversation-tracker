<?php

declare(strict_types=1);

namespace App\Actions\Auth;

use App\Models\User;
use App\Support\TwoFactorAuthentication;

/**
 * Checks a second factor and makes it unusable again.
 *
 * A TOTP advances the replay guard to the accepted counter; a recovery code is
 * removed from the stored hashes the moment it matches. Both paths are a write,
 * so this belongs in an action rather than the challenge controller.
 */
final readonly class VerifyTwoFactorCode
{
    public function __construct(
        private TwoFactorAuthentication $twoFactor,
    ) {}

    /**
     * @param  string|null  $code  the six-digit authenticator code
     * @param  string|null  $recoveryCode  a recovery code, with or without dashes
     */
    public function handle(
        User $user,
        ?string $code,
        ?string $recoveryCode,
    ): bool {
        $secret = $user->two_factor_secret;

        if ($secret !== null && $code !== null && $code !== '') {
            $accepted = $this->twoFactor->verify(
                $secret,
                $code,
                $user->two_factor_last_used_at,
                now()->getTimestamp(),
            );

            if ($accepted === false) {
                return false;
            }

            $user->forceFill(['two_factor_last_used_at' => $accepted])->save();

            return true;
        }

        if ($recoveryCode !== null && $recoveryCode !== '') {
            $hashes = $user->two_factor_recovery_codes ?? [];
            $matched = $this->twoFactor->matchingRecoveryCode($hashes, $recoveryCode);

            if ($matched === null) {
                return false;
            }

            $remaining = array_values(array_filter(
                $hashes,
                fn (string $hash): bool => $hash !== $matched,
            ));

            $user->forceFill(['two_factor_recovery_codes' => $remaining])->save();

            return true;
        }

        return false;
    }
}
