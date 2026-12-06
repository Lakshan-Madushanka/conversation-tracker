<?php

declare(strict_types=1);

namespace App\Actions\Auth;

use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

/**
 * Creates a learner's account, signs them in and sends the verification
 * email. An address that already has an account is refused without creating
 * anything and without saying the account exists.
 */
final class RegisterUser
{
    /**
     * @throws ValidationException when the address already belongs to an account
     */
    public function handle(string $name, string $email, string $password): User
    {
        if (User::query()->where('email', $email)->exists()) {
            throw ValidationException::withMessages([
                'email' => 'We could not create your account. If you have an account, sign in or reset your password.',
            ]);
        }

        $user = User::query()->create([
            'name' => $name,
            'email' => $email,
            'password' => $password,
        ]);

        Auth::guard('web')->login($user);
        request()->session()->regenerate();

        $user->sendEmailVerificationNotification();

        return $user;
    }
}
