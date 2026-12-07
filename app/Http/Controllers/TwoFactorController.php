<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\Account\DisableTwoFactor;
use App\Actions\Account\RegenerateRecoveryCodes;
use App\Actions\Auth\VerifyTwoFactorCode;
use App\Http\Requests\Account\DisableTwoFactorRequest;
use App\Http\Requests\Account\RegenerateRecoveryCodesRequest;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Validation\ValidationException;

/**
 * Turning two-factor off, and replacing its recovery codes.
 *
 * Both actions sit behind a session already signed in with the factor, plus a
 * fresh password or code, so a borrowed browser cannot undo the protection.
 * They carry no Turnstile because they are post-credential, session-bound and
 * covered by the two-factor limiter.
 */
final class TwoFactorController extends Controller
{
    /**
     * @throws ValidationException when the current code does not match
     */
    public function destroy(
        DisableTwoFactorRequest $request,
        VerifyTwoFactorCode $verifyTwoFactorCode,
        DisableTwoFactor $disableTwoFactor,
    ): RedirectResponse {
        /** @var User $user */
        $user = $request->user();

        abort_unless($user->hasTwoFactorEnabled(), 404);

        if (! $verifyTwoFactorCode->handle(
            $user,
            $this->input($request->string('code')->toString()),
            $this->input($request->string('recovery_code')->toString()),
        )) {
            throw $this->codeFailure();
        }

        $disableTwoFactor->handle($user);

        return redirect()->route('settings.security')->with(
            'status',
            'Two-factor authentication is off.',
        );
    }

    /**
     * @throws ValidationException when a social-only account supplies no valid code
     */
    public function regenerateRecoveryCodes(
        RegenerateRecoveryCodesRequest $request,
        VerifyTwoFactorCode $verifyTwoFactorCode,
        RegenerateRecoveryCodes $regenerateRecoveryCodes,
    ): RedirectResponse {
        /** @var User $user */
        $user = $request->user();

        abort_unless($user->hasTwoFactorEnabled(), 404);

        // A password account already proved itself above. A social-only account
        // has no password, so a current code is its proof.
        if (! $user->hasPassword() && ! $verifyTwoFactorCode->handle(
            $user,
            $this->input($request->string('code')->toString()),
            $this->input($request->string('recovery_code')->toString()),
        )) {
            throw $this->codeFailure();
        }

        $codes = $regenerateRecoveryCodes->handle($user);

        return redirect()->route('settings.security')
            ->with('status', 'Your recovery codes have been replaced.')
            ->with('recovery_codes', $codes);
    }

    private function input(string $value): ?string
    {
        return $value === '' ? null : $value;
    }

    private function codeFailure(): ValidationException
    {
        return ValidationException::withMessages([
            'code' => 'That code did not match. Try again or use a recovery code.',
        ]);
    }
}
