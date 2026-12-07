<?php

declare(strict_types=1);

namespace App\Actions\Account;

use App\Enums\SecurityEvent;
use App\Models\User;
use App\Notifications\SecurityNotice;
use App\Support\TwoFactorAuthentication;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Confirms a pending setup and issues the one-time recovery codes.
 *
 * The accepted TOTP counter is stored, so the code used to confirm setup cannot
 * be replayed at the first sign-in. Every other session is ended because it was
 * opened without the second factor; the current one stays.
 */
final readonly class ConfirmTwoFactorSetup
{
    public function __construct(
        private TwoFactorAuthentication $twoFactor,
    ) {}

    /**
     * @return list<string> the plaintext recovery codes, shown exactly once
     *
     * @throws ValidationException when the code does not match the pending secret
     */
    public function handle(User $user, string $code, string $currentSessionId): array
    {
        $secret = $user->two_factor_secret;

        if ($secret === null) {
            throw ValidationException::withMessages([
                'code' => 'That code did not match. Check your authenticator app and try again.',
            ]);
        }

        $accepted = $this->twoFactor->verify(
            $secret,
            $code,
            $user->two_factor_last_used_at,
            now()->getTimestamp(),
        );

        if ($accepted === false) {
            throw ValidationException::withMessages([
                'code' => 'That code did not match. Check your authenticator app and try again.',
            ]);
        }

        $codes = $this->twoFactor->generateRecoveryCodes();

        $user->forceFill([
            'two_factor_confirmed_at' => now(),
            'two_factor_last_used_at' => $accepted,
            'two_factor_recovery_codes' => array_map(
                $this->twoFactor->hashRecoveryCode(...),
                $codes,
            ),
            'remember_token' => Str::random(60),
        ])->save();

        DB::table('sessions')
            ->where('user_id', $user->getKey())
            ->where('id', '!=', $currentSessionId)
            ->delete();

        $user->notify(new SecurityNotice(SecurityEvent::TwoFactorEnabled));

        return $codes;
    }
}
