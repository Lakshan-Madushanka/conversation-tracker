<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\Account\BeginTwoFactorSetup;
use App\Actions\Account\CancelTwoFactorSetup;
use App\Actions\Account\ConfirmTwoFactorSetup;
use App\Http\Requests\Account\ConfirmTwoFactorRequest;
use App\Http\Requests\Account\StartTwoFactorSetupRequest;
use App\Http\Resources\TwoFactorStatusResource;
use App\Models\User;
use App\Support\TwoFactorAuthentication;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Setting up two-factor authentication.
 *
 * The secret is shown only while a setup is pending. Confirming returns the
 * plaintext recovery codes once, in a flash; no later read can recover them.
 *
 * These forms carry no Turnstile: they are post-credential, session-bound and
 * covered by the two-factor limiter.
 */
final class TwoFactorSetupController extends Controller
{
    public function show(
        Request $request,
        TwoFactorAuthentication $twoFactorAuthentication,
    ): Response|RedirectResponse {
        /** @var User $user */
        $user = $request->user();

        if ($user->hasTwoFactorEnabled()) {
            return redirect()->route('settings.security')->with(
                'status',
                'Two-factor authentication is already on.',
            );
        }

        $pending = $user->hasPendingTwoFactorSetup();
        $secret = $pending ? $user->two_factor_secret : null;

        return Inertia::render('settings/TwoFactorSetup', [
            'has_password' => $user->hasPassword(),
            'two_factor' => (new TwoFactorStatusResource($user))->resolve(),
            'secret' => $secret === null ? null : $this->grouped($secret),
            'qr_code' => $secret === null ? null : $twoFactorAuthentication->qrCodeDataUri(
                (string) config('app.name'),
                $user->email,
                $secret,
            ),
            'status' => session('status'),
        ]);
    }

    public function store(
        StartTwoFactorSetupRequest $request,
        BeginTwoFactorSetup $beginTwoFactorSetup,
    ): RedirectResponse {
        /** @var User $user */
        $user = $request->user();

        abort_if($user->hasTwoFactorEnabled(), 404);

        $beginTwoFactorSetup->handle($user);

        return redirect()->route('settings.security.two-factor.setup')->with(
            'status',
            'Scan the QR code with your authenticator app, then enter the six-digit code.',
        );
    }

    public function confirm(
        ConfirmTwoFactorRequest $request,
        ConfirmTwoFactorSetup $confirmTwoFactorSetup,
    ): RedirectResponse {
        /** @var User $user */
        $user = $request->user();

        abort_unless($user->hasPendingTwoFactorSetup(), 404);

        $codes = $confirmTwoFactorSetup->handle(
            $user,
            $request->string('code')->toString(),
            $request->session()->getId(),
        );

        return redirect()->route('settings.security')
            ->with('status', 'Two-factor authentication is on.')
            ->with('recovery_codes', $codes);
    }

    public function cancel(
        Request $request,
        CancelTwoFactorSetup $cancelTwoFactorSetup,
    ): RedirectResponse {
        /** @var User $user */
        $user = $request->user();

        abort_if($user->hasTwoFactorEnabled(), 404);
        abort_unless($user->hasPendingTwoFactorSetup(), 404);

        $cancelTwoFactorSetup->handle($user);

        return redirect()->route('settings.security')->with(
            'status',
            'Two-factor setup was cancelled.',
        );
    }

    /** Group the secret in fours so it is easy to read and type. */
    private function grouped(string $secret): string
    {
        return implode(' ', str_split($secret, 4));
    }
}
