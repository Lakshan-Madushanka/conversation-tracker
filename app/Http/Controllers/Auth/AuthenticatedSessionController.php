<?php

declare(strict_types=1);

namespace App\Http\Controllers\Auth;

use App\Actions\Auth\AttemptSignIn;
use App\Actions\Auth\BeginTwoFactorChallenge;
use App\Actions\Auth\CompleteSignIn;
use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use App\Support\KnownDeviceCookie;
use App\Support\SafeIntendedUrl;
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
            'dev_login' => $this->devLogin(),
        ]);
    }

    /**
     * The local-only developer panel: where to post the role, and the roles
     * the account enum offers. The route comes from the dev dependency, so it
     * is resolved only in the local branch where that dependency is installed.
     *
     * @return array{login_url: string, roles: list<array{value: string, label: string}>}|null
     */
    private function devLogin(): ?array
    {
        if (! app()->environment('local')) {
            return null;
        }

        return [
            'login_url' => route('loginLinkLogin'),
            'roles' => array_map(
                fn (UserRole $role): array => [
                    'value' => $role->value,
                    'label' => $role->label(),
                ],
                UserRole::cases(),
            ),
        ];
    }

    /**
     * @throws ValidationException
     */
    public function store(
        LoginRequest $request,
        AttemptSignIn $attemptSignIn,
        BeginTwoFactorChallenge $beginTwoFactorChallenge,
        CompleteSignIn $completeSignIn,
    ): RedirectResponse {
        $result = $attemptSignIn->handle(
            $request->string('email')->toString(),
            $request->string('password')->toString(),
        );

        $user = $result['user'];
        $remember = $request->boolean('remember');

        // The password is right, but it is not enough on its own. Nothing is
        // authenticated until the challenge passes.
        if ($user->hasTwoFactorEnabled()) {
            $beginTwoFactorChallenge->handle($user, $remember, $result['restore']);

            return redirect()->route('two-factor.challenge');
        }

        $completed = $completeSignIn->handle(
            $user,
            $remember,
            $result['restore'],
            $this->deviceToken($request),
            $request->userAgent(),
            $request->ip(),
        );

        $response = redirect()->to(SafeIntendedUrl::pull($request) ?? route('home'));

        if ($completed['restored']) {
            $response->with('status', 'Your account has been restored.');
        }

        if ($completed['device_token'] !== null) {
            $response->withCookie(KnownDeviceCookie::make($completed['device_token']));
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

    private function deviceToken(Request $request): ?string
    {
        $token = $request->cookie(KnownDeviceCookie::NAME);

        return is_string($token) ? $token : null;
    }
}
