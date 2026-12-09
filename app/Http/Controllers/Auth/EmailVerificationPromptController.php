<?php

declare(strict_types=1);

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Support\SafeIntendedUrl;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Tells a signed-in learner their address still needs confirming, unless it
 * already is; then there is nothing to wait for.
 */
class EmailVerificationPromptController extends Controller
{
    public function __invoke(Request $request): Response|RedirectResponse
    {
        $user = $request->user();

        if ($user !== null && $user->hasVerifiedEmail()) {
            return redirect()->to(SafeIntendedUrl::pull($request) ?? route('home'));
        }

        return Inertia::render('auth/VerifyEmail', [
            'status' => session('status'),
        ]);
    }
}
