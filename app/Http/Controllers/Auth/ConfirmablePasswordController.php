<?php

declare(strict_types=1);

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\ConfirmPasswordRequest;
use App\Models\User;
use App\Support\LandingPage;
use App\Support\SafeIntendedUrl;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Confirms the current password before a sensitive screen opens, and remembers
 * when that confirmation happened so the learner is asked again after the
 * configured timeout.
 */
class ConfirmablePasswordController extends Controller
{
    public function show(): Response
    {
        return Inertia::render('auth/ConfirmPassword');
    }

    /**
     * @throws ValidationException
     */
    public function store(ConfirmPasswordRequest $request): RedirectResponse
    {
        $valid = Auth::guard('web')->validate([
            'email' => $request->user()?->email,
            'password' => $request->string('password')->toString(),
        ]);

        if (! $valid) {
            throw ValidationException::withMessages([
                'password' => 'The password is incorrect.',
            ]);
        }

        $request->session()->put('auth.password_confirmed_at', time());

        $user = $request->user();
        $fallback = $user instanceof User ? LandingPage::defaultFor($user) : route('home');

        return redirect()->to(SafeIntendedUrl::pull($request) ?? $fallback);
    }
}
