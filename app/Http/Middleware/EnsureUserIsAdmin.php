<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Keeps the account-level tools in admin hands.
 *
 * A signed-in learner is not enough: only a verified admin reaches these
 * routes, and a suspended admin is refused with the same plain 403. Broader
 * refusal of a suspended account at every sign-in seam belongs to F16 Step 2;
 * this gate only closes the admin area. A guest never gets this far because the
 * auth and verified middleware run first, and a refusal says nothing about what
 * exists behind it.
 */
final class EnsureUserIsAdmin
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user instanceof User) {
            // A guest belongs at sign-in, not here. The auth middleware owns
            // this on the normal stack, but this gate stays safe on its own.
            return redirect()->guest(route('login'));
        }

        if (! $user->role->isAdmin() || $user->isSuspended()) {
            abort(403);
        }

        $response = $next($request);
        $response->headers->set('X-Robots-Tag', 'noindex, nofollow');

        return $response;
    }
}
