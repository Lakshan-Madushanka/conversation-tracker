<?php

declare(strict_types=1);

namespace App\Http\Controllers\Auth;

use App\Actions\Auth\BeginTwoFactorChallenge;
use App\Actions\Auth\CompleteSignIn;
use App\Actions\Auth\ResetPassword;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\NewPasswordRequest;
use App\Models\User;
use App\Support\KnownDeviceCookie;
use App\Support\LandingPage;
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
    public function store(
        NewPasswordRequest $request,
        ResetPassword $resetPassword,
        BeginTwoFactorChallenge $beginTwoFactorChallenge,
        CompleteSignIn $completeSignIn,
    ): RedirectResponse {
        $user = $resetPassword->handle([
            'email' => $request->string('email')->toString(),
            'password' => $request->string('password')->toString(),
            'password_confirmation' => $request->string('password_confirmation')->toString(),
            'token' => $request->string('token')->toString(),
        ]);

        if (! $user instanceof User) {
            throw ValidationException::withMessages([
                'email' => 'This password reset link is no longer valid.',
            ]);
        }

        // A reset is a password sign-in, so an enabled second factor still has
        // to be passed before the new password authenticates anyone.
        if ($user->hasTwoFactorEnabled()) {
            $beginTwoFactorChallenge->handle($user, false, false);

            return redirect()->route('two-factor.challenge');
        }

        $deviceToken = $request->cookie(KnownDeviceCookie::NAME);

        $completed = $completeSignIn->handle(
            $user,
            false,
            false,
            is_string($deviceToken) ? $deviceToken : null,
            $request->userAgent(),
            $request->ip(),
        );

        $response = redirect()->to(LandingPage::defaultFor($user))->with(
            'status',
            'Your password has been reset.',
        );

        if ($completed['device_token'] !== null) {
            $response->withCookie(KnownDeviceCookie::make($completed['device_token']));
        }

        return $response;
    }
}
