<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Keeps the whole-database backup in admin hands.
 *
 * The dump holds every account's learning data, so a signed-in learner is not
 * enough: only an admin reaches these routes. A refusal is a plain 403, which
 * says nothing about what exists behind it, and a guest never gets this far
 * because the auth and verified middleware run first.
 */
final class EnsureUserIsAdmin
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user instanceof User || ! $user->role->isAdmin()) {
            abort(403);
        }

        return $next($request);
    }
}
