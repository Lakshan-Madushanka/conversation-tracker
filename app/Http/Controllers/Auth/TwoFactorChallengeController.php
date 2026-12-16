<?php

declare(strict_types=1);

namespace App\Http\Controllers\Auth;

use App\Actions\Auth\BeginTwoFactorChallenge;
use App\Actions\Auth\CompleteSignIn;
use App\Actions\Auth\VerifyTwoFactorCode;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\TwoFactorChallengeRequest;
use App\Models\User;
use App\Support\AccountSuspension;
use App\Support\KnownDeviceCookie;
use App\Support\LandingPage;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The second-factor screen between a verified password and a signed-in session.
 *
 * The address carries no auth or guest middleware: the pending state in the
 * session is the only thing that may open it, and the learner is not
 * authenticated until a code succeeds. No answer reveals whether the account
 * exists, whether two-factor is on, or which part of a code was wrong.
 */
final class TwoFactorChallengeController extends Controller
{
    private const string EXPIRED_MESSAGE = 'Your sign-in attempt expired. Please sign in again.';

    public function show(Request $request): Response|RedirectResponse
    {
        if (Auth::guard('web')->check()) {
            $user = $request->user();

            return redirect()->to(
                $user instanceof User ? LandingPage::defaultFor($user) : route('home'),
            );
        }

        $pending = BeginTwoFactorChallenge::pending();

        if ($pending === null) {
            return redirect()->route('login')->with('status', self::EXPIRED_MESSAGE);
        }

        if ($pending['user']->isSuspended()) {
            BeginTwoFactorChallenge::clear();

            return redirect()->route('login')->withErrors([
                'email' => AccountSuspension::message(),
            ]);
        }

        return Inertia::render('auth/TwoFactorChallenge', [
            'status' => session('status'),
        ]);
    }

    /**
     * @throws ValidationException
     */
    public function store(
        TwoFactorChallengeRequest $request,
        VerifyTwoFactorCode $verifyTwoFactorCode,
        CompleteSignIn $completeSignIn,
    ): RedirectResponse {
        $pending = BeginTwoFactorChallenge::pending();

        if ($pending === null) {
            return redirect()->route('login')->with('status', self::EXPIRED_MESSAGE);
        }

        if ($pending['user']->isSuspended()) {
            BeginTwoFactorChallenge::clear();

            return redirect()->route('login')->withErrors([
                'email' => AccountSuspension::message(),
            ]);
        }

        $code = $request->string('code')->toString();
        $recoveryCode = $request->string('recovery_code')->toString();

        if (! $verifyTwoFactorCode->handle(
            $pending['user'],
            $code !== '' ? $code : null,
            $recoveryCode !== '' ? $recoveryCode : null,
        )) {
            throw ValidationException::withMessages([
                'code' => 'That code did not match. Try again or use a recovery code.',
            ]);
        }

        BeginTwoFactorChallenge::clear();

        $deviceToken = $request->cookie(KnownDeviceCookie::NAME);

        $completed = $completeSignIn->handle(
            $pending['user'],
            $pending['remember'],
            $pending['restore'],
            is_string($deviceToken) ? $deviceToken : null,
            $request->userAgent(),
            $request->ip(),
        );

        $response = redirect()->to(LandingPage::for($request, $pending['user']));

        if ($completed['restored']) {
            $response->with('status', 'Your account has been restored.');
        }

        if ($completed['device_token'] !== null) {
            $response->withCookie(KnownDeviceCookie::make($completed['device_token']));
        }

        return $response;
    }

    public function cancel(Request $request): RedirectResponse
    {
        BeginTwoFactorChallenge::clear();

        return redirect()->route('login')->with(
            'status',
            'Sign-in cancelled. You can start again.',
        );
    }
}
