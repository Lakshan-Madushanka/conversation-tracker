<?php

declare(strict_types=1);

namespace App\Actions\Auth;

use App\Models\User;
use App\Support\AccountDeletionRules;
use App\Support\AccountSuspension;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Sign-in for every account state, without authenticating.
 *
 * Credentials are verified here; the login itself happens in CompleteSignIn
 * once any second factor has passed. A locked account inside its window is
 * reported as restorable but is not restored yet, and a locked account past it
 * is refused with the same generic message as a wrong password.
 */
final readonly class AttemptSignIn
{
    /**
     * @return array{user: User, restore: bool}
     *
     * @throws ValidationException when the credentials do not match or the account is past its window
     */
    public function handle(string $email, string $password): array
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

            if ($user->isSuspended()) {
                throw $this->suspendedFailure();
            }

            return ['user' => $user, 'restore' => true];
        }

        // A social-only account has no hash to compare against; the answer is
        // the same generic failure as a wrong password.
        if ($user === null || ! $user->hasPassword()) {
            throw $this->genericFailure();
        }

        if (! Hash::check($password, (string) $user->password)) {
            throw $this->genericFailure();
        }

        if ($user->isSuspended()) {
            throw $this->suspendedFailure();
        }

        return ['user' => $user, 'restore' => false];
    }

    private function genericFailure(): ValidationException
    {
        return ValidationException::withMessages([
            'email' => 'These credentials do not match our records.',
        ]);
    }

    private function suspendedFailure(): ValidationException
    {
        return ValidationException::withMessages([
            'email' => AccountSuspension::message(),
        ]);
    }
}
