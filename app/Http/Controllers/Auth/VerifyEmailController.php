<?php

declare(strict_types=1);

namespace App\Http\Controllers\Auth;

use App\Actions\Auth\MarkEmailAsVerified;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\LandingPage;
use App\Support\SafeIntendedUrl;
use Illuminate\Foundation\Auth\EmailVerificationRequest;
use Illuminate\Http\RedirectResponse;

/**
 * The signed link in the verification email. The request has already checked
 * the signature and that it belongs to this learner, so unlocking the app is
 * all that is left.
 */
class VerifyEmailController extends Controller
{
    public function __invoke(EmailVerificationRequest $request, MarkEmailAsVerified $markEmailAsVerified): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        $markEmailAsVerified->handle($user);

        $fallback = $user->role->isAdmin()
            ? LandingPage::defaultFor($user)
            : route('home').'?verified=1';

        return redirect()->to(SafeIntendedUrl::pull($request) ?? $fallback);
    }
}
