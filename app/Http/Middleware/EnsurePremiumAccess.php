<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Keeps Review, Progress and other Premium screens behind active access.
 *
 * A learner without a subscription or a running trial is sent to the plans
 * with a calm explanation, never a bare error. A guest is sent to sign in, so
 * the gate stays safe if it is ever mounted without auth.
 */
final class EnsurePremiumAccess
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user instanceof User) {
            return redirect()->guest(route('login'));
        }

        if (! $user->hasPremiumAccess()) {
            return redirect()
                ->route('plans.index')
                ->with('premium_locked', true);
        }

        return $next($request);
    }
}
