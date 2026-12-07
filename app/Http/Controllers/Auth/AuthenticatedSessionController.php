<?php

declare(strict_types=1);

namespace App\Http\Controllers\Auth;

use App\Actions\Auth\AttemptSignIn;
use App\Actions\Auth\RecordKnownDevice;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use App\Support\KnownDeviceCookie;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Sign in and sign out. A failed attempt answers the same way whether the
 * address exists or the password was wrong, a locked account stays
 * indistinguishable from bad credentials, and a successful one regenerates
 * the session before returning to the address the learner originally asked
 * for.
 */
class AuthenticatedSessionController extends Controller
{
    public function create(): Response
    {
        return Inertia::render('auth/Login', [
            'status' => session('status'),
        ]);
    }

    /**
     * @throws ValidationException
     */
    public function store(
        LoginRequest $request,
        AttemptSignIn $attemptSignIn,
        RecordKnownDevice $recordKnownDevice,
    ): RedirectResponse {
        $result = $attemptSignIn->handle(
            $request->string('email')->toString(),
            $request->string('password')->toString(),
            $request->boolean('remember'),
        );

        $request->session()->regenerate();

        $deviceToken = $request->cookie(KnownDeviceCookie::NAME);
        $newToken = $recordKnownDevice->handle(
            $result['user'],
            is_string($deviceToken) ? $deviceToken : null,
            $request->userAgent(),
            $request->ip(),
        );

        $response = redirect()->intended(route('home'));

        if ($result['restored']) {
            $response->with('status', 'Your account has been restored.');
        }

        if ($newToken !== null) {
            $response->withCookie(KnownDeviceCookie::make($newToken));
        }

        return $response;
    }

    public function destroy(Request $request): RedirectResponse
    {
        Auth::guard('web')->logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect('/');
    }
}
