<?php

declare(strict_types=1);

namespace App\Actions\Auth;

use App\Enums\SecurityEvent;
use App\Models\User;
use App\Notifications\SecurityNotice;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Session;
use Illuminate\Support\Str;

/**
 * Completes a password reset through Laravel's password broker, so the token
 * is checked and burned exactly once.
 *
 * A successful reset rotates the remember token, ends the learner's other
 * sessions, signs the resetting browser in, and sends a security notice.
 */
final class ResetPassword
{
    /**
     * @param  array{email: string, password: string, password_confirmation: string, token: string}  $credentials
     * @return string one of the password broker's status constants
     */
    public function handle(array $credentials): string
    {
        return Password::broker()->reset(
            $credentials,
            function (User $user, string $password): void {
                $user->forceFill([
                    'password' => $password,
                    'remember_token' => Str::random(60),
                ])->save();

                // A recovery link ends every other device, whichever session
                // made the change.
                DB::table('sessions')->where('user_id', $user->getKey())->delete();

                Auth::guard('web')->login($user);
                Session::regenerate();

                $user->notify(new SecurityNotice(SecurityEvent::PasswordReset));
            },
        );
    }
}
