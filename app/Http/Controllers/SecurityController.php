<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\Account\ChangePassword;
use App\Actions\Account\DisconnectSocialAccount;
use App\Actions\Account\RevokeOtherSessions;
use App\Actions\Account\RevokeSession;
use App\Http\Requests\Account\ChangePasswordRequest;
use App\Http\Requests\Account\SetPasswordRequest;
use App\Http\Resources\ActiveSessionResource;
use App\Http\Resources\SocialAccountResource;
use App\Http\Resources\TwoFactorStatusResource;
use App\Models\SocialAccount;
use App\Models\User;
use App\Queries\ActiveSessions;
use App\Support\SocialProviders;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The Security screen: the password, and the devices signed in to the
 * account.
 *
 * Revoking the browser making the request signs it out; revoking any other
 * device leaves this one signed in. Every answer is scoped to the account
 * making the request.
 */
final class SecurityController extends Controller
{
    public function show(Request $request, ActiveSessions $activeSessions): Response
    {
        /** @var User $user */
        $user = $request->user();

        $currentSessionId = $request->session()->getId();

        $sessions = $activeSessions
            ->for($user, now())
            ->map(fn (object $row): array => (new ActiveSessionResource(
                $row,
                $currentSessionId,
            ))->resolve())
            ->values();

        $socialAccounts = SocialAccount::query()
            ->where('user_id', $user->getKey())
            ->orderBy('provider')
            ->get()
            ->map(fn (SocialAccount $account): array => (new SocialAccountResource(
                $account,
            ))->resolve())
            ->values();

        return Inertia::render('settings/Security', [
            'has_password' => $user->hasPassword(),
            'two_factor' => (new TwoFactorStatusResource($user))->resolve(),
            'recovery_codes' => session('recovery_codes'),
            'social_accounts' => $socialAccounts,
            'sessions' => $sessions,
            'status' => session('status'),
        ]);
    }

    public function updatePassword(
        ChangePasswordRequest $request,
        ChangePassword $changePassword,
    ): RedirectResponse {
        /** @var User $user */
        $user = $request->user();

        $changePassword->handle(
            $user,
            $request->string('password')->toString(),
            $request->session()->getId(),
        );

        return back()->with(
            'status',
            'Your password has been changed. Other devices have been signed out.',
        );
    }

    public function setPassword(
        SetPasswordRequest $request,
        ChangePassword $changePassword,
    ): RedirectResponse {
        /** @var User $user */
        $user = $request->user();

        // Once a password exists, changing it belongs to the password card.
        abort_unless(! $user->hasPassword(), 404);

        $changePassword->handle(
            $user,
            $request->string('password')->toString(),
            $request->session()->getId(),
        );

        return back()->with(
            'status',
            'Your password has been set. You can now sign in with it.',
        );
    }

    public function disconnectSocial(
        Request $request,
        string $provider,
        DisconnectSocialAccount $disconnectSocialAccount,
    ): RedirectResponse {
        abort_unless(SocialProviders::isEnabled($provider), 404);

        /** @var User $user */
        $user = $request->user();

        $disconnectSocialAccount->handle($user, $provider);

        return back()->with(
            'status',
            SocialProviders::label($provider).' has been disconnected.',
        );
    }

    public function destroySession(
        Request $request,
        string $sessionToken,
        RevokeSession $revokeSession,
    ): RedirectResponse {
        /** @var User $user */
        $user = $request->user();

        $deleted = $revokeSession->handle((int) $user->getKey(), $sessionToken);

        if ($deleted === null) {
            abort(404);
        }

        if ($deleted === $request->session()->getId()) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('login')->with(
                'status',
                'You have been signed out on this device.',
            );
        }

        return back()->with('status', 'That device has been signed out.');
    }

    public function destroyOtherSessions(
        Request $request,
        RevokeOtherSessions $revokeOtherSessions,
    ): RedirectResponse {
        /** @var User $user */
        $user = $request->user();

        $count = $revokeOtherSessions->handle(
            (int) $user->getKey(),
            $request->session()->getId(),
        );

        return back()->with('status', match (true) {
            $count === 0 => 'There were no other sessions to sign out.',
            $count === 1 => 'One other device has been signed out.',
            default => $count.' other devices have been signed out.',
        });
    }
}
