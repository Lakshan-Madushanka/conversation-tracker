<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\Account\ConfirmEmailChange;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Completes an email change from the signed link sent to the new address.
 *
 * The signature, the account id and the pending address's hash must all match
 * the signed-in learner, so a forwarded or guessed link changes nothing.
 */
final class EmailChangeController extends Controller
{
    public function __invoke(
        Request $request,
        ConfirmEmailChange $confirmEmailChange,
    ): RedirectResponse {
        $user = $request->user();

        if (! $user instanceof User) {
            abort(403);
        }

        if ((int) $request->route('id') !== (int) $user->getKey()) {
            abort(403);
        }

        $pending = $user->pending_email;
        $hash = (string) $request->route('hash');

        if ($pending === null || ! hash_equals(sha1($pending), $hash)) {
            abort(403);
        }

        if (! $confirmEmailChange->handle($user)) {
            return redirect()
                ->route('settings.account')
                ->withErrors([
                    'email' => 'That email address is no longer available. Choose another.',
                ]);
        }

        return redirect()
            ->route('settings.account')
            ->with('status', 'Your email address has been updated.');
    }
}
