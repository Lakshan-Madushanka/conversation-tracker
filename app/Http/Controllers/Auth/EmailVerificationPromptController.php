<?php

declare(strict_types=1);

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\LandingPage;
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

        if ($user instanceof User && $user->hasVerifiedEmail()) {
            return redirect()->to(LandingPage::for($request, $user));
        }

        return Inertia::render('auth/VerifyEmail', [
            'status' => session('status'),
        ]);
    }
}
