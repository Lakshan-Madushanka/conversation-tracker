<?php

declare(strict_types=1);

namespace App\Http\Controllers\Auth;

use App\Actions\Auth\SendEmailVerification;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\SafeIntendedUrl;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Sends another verification email. The route throttles resends, and the
 * answer stays the same whether or not a new link was actually sent.
 */
class EmailVerificationNotificationController extends Controller
{
    public function store(Request $request, SendEmailVerification $sendEmailVerification): RedirectResponse
    {
        $user = $request->user();

        if ($user instanceof User && $user->hasVerifiedEmail()) {
            return redirect()->to(SafeIntendedUrl::pull($request) ?? route('home'));
        }

        if ($user instanceof User) {
            $sendEmailVerification->handle($user);
        }

        return back()->with('status', 'verification-link-sent');
    }
}
