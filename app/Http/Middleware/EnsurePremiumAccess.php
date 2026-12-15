<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Models\User;
use App\Queries\PlanCatalogue;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Keeps Review, Progress and other Premium screens behind active access.
 *
 * A learner without a subscription or a running trial is sent to the plans
 * with a calm explanation, never a bare error. While no plan is active
 * Premium is not on sale, so the learner is sent home instead of a plans
 * screen they cannot buy from. A guest is sent to sign in, so the gate stays
 * safe if it is ever mounted without auth.
 *
 * A screen asked for by name is redirected because the learner can read the
 * explanation; an API call answers with the refusal instead, because the page
 * that asked is the one that has to say what happened.
 */
final readonly class EnsurePremiumAccess
{
    public function __construct(private PlanCatalogue $catalogue) {}

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user instanceof User) {
            return $request->expectsJson()
                ? $this->refusal('signed_out', 'Sign in to use this feature.', 401, null)
                : redirect()->guest(route('login'));
        }

        if (! $user->hasPremiumAccess()) {
            $plansUrl = $this->catalogue->offered() ? route('plans.index') : null;

            if ($request->expectsJson()) {
                return $this->refusal(
                    'premium_required',
                    'This feature needs an active subscription or trial.',
                    403,
                    $plansUrl,
                );
            }

            if ($plansUrl === null) {
                return redirect()
                    ->route('home')
                    ->with('error', 'Premium is not available right now. Please check back soon.');
            }

            return redirect()
                ->route('plans.index')
                ->with('premium_locked', true);
        }

        return $next($request);
    }

    private function refusal(string $reason, string $message, int $status, ?string $plansUrl): JsonResponse
    {
        return response()->json([
            'reason' => $reason,
            'message' => $message,
            'plans_url' => $plansUrl,
        ], $status);
    }
}
