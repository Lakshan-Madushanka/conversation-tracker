<?php

declare(strict_types=1);

namespace App\Http\Controllers\Auth;

use App\Actions\Auth\ResetPassword;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\NewPasswordRequest;
use Illuminate\Contracts\Auth\PasswordBroker;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Setting a new password from a recovery link. The token is checked and burned
 * by the broker, so a reused or expired link fails calmly.
 */
class NewPasswordController extends Controller
{
    public function create(Request $request): Response
    {
        return Inertia::render('auth/ResetPassword', [
            'email' => $request->string('email')->toString(),
            'token' => $request->route('token'),
        ]);
    }

    /**
     * @throws ValidationException when the link is no longer valid
     */
    public function store(NewPasswordRequest $request, ResetPassword $resetPassword): RedirectResponse
    {
        $status = $resetPassword->handle([
            'email' => $request->string('email')->toString(),
            'password' => $request->string('password')->toString(),
            'password_confirmation' => $request->string('password_confirmation')->toString(),
            'token' => $request->string('token')->toString(),
        ]);

        if ($status === PasswordBroker::PASSWORD_RESET) {
            return redirect()->route('home')->with(
                'status',
                'Your password has been reset.',
            );
        }

        throw ValidationException::withMessages([
            'email' => 'This password reset link is no longer valid.',
        ]);
    }
}
