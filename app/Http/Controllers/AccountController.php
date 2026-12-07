<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\Account\RequestAccountDeletion;
use App\Actions\Account\RequestEmailChange;
use App\Actions\Account\UpdateName;
use App\Http\Requests\Account\ChangeEmailRequest;
use App\Http\Requests\Account\DeleteAccountRequest;
use App\Http\Requests\Account\UpdateNameRequest;
use App\Http\Resources\AccountResource;
use App\Models\User;
use App\Support\AccountDeletionRules;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The Account screen and the changes it can make: the display name, a
 * verified email move, and locking the account for deletion.
 */
final class AccountController extends Controller
{
    public function show(Request $request): Response
    {
        /** @var User $user */
        $user = $request->user();

        return Inertia::render('settings/Account', [
            'account' => (new AccountResource($user))->resolve(),
            'deletion' => [
                'grace_days' => AccountDeletionRules::GRACE_DAYS,
                'confirmation_word' => AccountDeletionRules::CONFIRMATION_WORD,
            ],
            'status' => session('status'),
        ]);
    }

    public function updateName(
        UpdateNameRequest $request,
        UpdateName $updateName,
    ): RedirectResponse {
        /** @var User $user */
        $user = $request->user();

        $updateName->handle($user, $request->string('name')->toString());

        return back()->with('status', 'Your name has been updated.');
    }

    public function requestEmailChange(
        ChangeEmailRequest $request,
        RequestEmailChange $requestEmailChange,
    ): RedirectResponse {
        /** @var User $user */
        $user = $request->user();

        $email = $requestEmailChange->handle(
            $user,
            $request->string('email')->toString(),
        );

        return back()->with(
            'status',
            'We sent a confirmation link to '.$email.'. Your current address stays until it is confirmed.',
        );
    }

    public function destroy(
        DeleteAccountRequest $request,
        RequestAccountDeletion $requestAccountDeletion,
    ): RedirectResponse {
        /** @var User $user */
        $user = $request->user();

        $purgeAt = $requestAccountDeletion->handle($user);

        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login')->with(
            'status',
            'Your account is locked and will be permanently deleted on '
                .$purgeAt->format('j M Y')
                .'. Sign in before then to restore it.',
        );
    }
}
