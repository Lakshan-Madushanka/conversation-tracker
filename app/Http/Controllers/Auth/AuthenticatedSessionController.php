<?php

declare(strict_types=1);

namespace App\Http\Controllers\Auth;

use App\Actions\Auth\AttemptSignIn;
use App\Actions\Auth\BeginTwoFactorChallenge;
use App\Actions\Auth\CompleteSignIn;
use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use App\Models\User;
use App\Support\KnownDeviceCookie;
use App\Support\LandingPage;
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
     * The local-only developer panel: the available accounts and its default.
     * The route comes from the dev dependency, so it is resolved only in the
     * local branch where that dependency is installed.
     *
     * @return array{
     *     login_url: string,
     *     accounts: list<array{id: int, name: string, email: string, role: string, role_label: string}>,
     *     default_account_id: int|null
     * }|null
     */
    private function devLogin(): ?array
    {
        if (! app()->environment('local')) {
            return null;
        }

        $accounts = User::query()
            ->whereIn('role', UserRole::values())
            ->orderBy('role')
            ->orderBy('id')
            ->get(['id', 'name', 'email', 'role']);

        $defaultAccount = $accounts->first(
            fn (User $account): bool => $account->email === 'developer-learner-01@example.test',
        ) ?? $accounts->first(
            fn (User $account): bool => $account->role === UserRole::Learner,
        ) ?? $accounts->first();

        return [
            'login_url' => route('loginLinkLogin'),
            'accounts' => array_values($accounts->map(fn (User $account): array => [
                'id' => $account->id,
                'name' => $account->name,
                'email' => $account->email,
                'role' => $account->role->value,
                'role_label' => $account->role->label(),
            ])->all()),
            'default_account_id' => $defaultAccount?->id,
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

        $response = redirect()->to(LandingPage::for($request, $user));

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
