<?php

declare(strict_types=1);

namespace App\Actions\Auth;

use App\Enums\SecurityEvent;
use App\Models\User;
use App\Notifications\SecurityNotice;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;

/**
 * Completes a password reset through Laravel's password broker, so the token
 * is checked and burned exactly once.
 *
 * A successful reset rotates the remember token, ends the learner's other
 * sessions and sends a security notice. It deliberately does not authenticate:
 * the controller decides whether a second factor must be passed first.
 */
final class ResetPassword
{
    /**
     * @param  array{email: string, password: string, password_confirmation: string, token: string}  $credentials
     * @return User|null the reset account, or null when the token is not valid
     */
    public function handle(array $credentials): ?User
    {
        $reset = null;

        Password::broker()->reset(
            $credentials,
            function (User $user, string $password) use (&$reset): void {
                $user->forceFill([
                    'password' => $password,
                    'remember_token' => Str::random(60),
                ])->save();

                // A recovery link ends every other device, whichever session
                // made the change.
                DB::table('sessions')->where('user_id', $user->getKey())->delete();

                $user->notify(new SecurityNotice(SecurityEvent::PasswordReset));

                $reset = $user;
            },
        );

        return $reset;
    }
}
