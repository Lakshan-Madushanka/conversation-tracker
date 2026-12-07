<?php

declare(strict_types=1);

namespace App\Actions\Auth;

use App\Actions\Account\RestoreAccount;
use App\Models\User;
use App\Support\AccountDeletionRules;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Sign-in for every account state.
 *
 * A locked account whose window is still open is restored and signed in; a
 * locked account past its window is refused with the same generic message as
 * a wrong password, so the lock is never distinguishable from bad
 * credentials.
 */
final readonly class AttemptSignIn
{
    public function __construct(
        private RestoreAccount $restoreAccount,
    ) {}

    /**
     * @return array{user: User, restored: bool}
     *
     * @throws ValidationException when the credentials do not match or the account is past its window
     */
    public function handle(string $email, string $password, bool $remember): array
    {
        $email = Str::lower(trim($email));
        $user = User::query()->where('email', $email)->first();

        if ($user !== null && $user->isPendingDeletion()) {
            $requestedAt = $user->deletion_requested_at;

            if (
                $requestedAt === null
                || ! $user->hasPassword()
                || ! Hash::check($password, (string) $user->password)
            ) {
                throw $this->genericFailure();
            }

            if (! AccountDeletionRules::isRestorable($requestedAt, now())) {
                throw $this->genericFailure();
            }

            $this->restoreAccount->handle($user);
            Auth::guard('web')->login($user, $remember);

            return ['user' => $user, 'restored' => true];
        }

        // A social-only account has no hash to compare against; the answer is
        // the same generic failure as a wrong password.
        if ($user !== null && ! $user->hasPassword()) {
            throw $this->genericFailure();
        }

        if (! Auth::guard('web')->attempt(['email' => $email, 'password' => $password], $remember)) {
            throw $this->genericFailure();
        }

        $authenticated = Auth::guard('web')->user();

        if (! $authenticated instanceof User) {
            throw $this->genericFailure();
        }

        return ['user' => $authenticated, 'restored' => false];
    }

    private function genericFailure(): ValidationException
    {
        return ValidationException::withMessages([
            'email' => 'These credentials do not match our records.',
        ]);
    }
}
