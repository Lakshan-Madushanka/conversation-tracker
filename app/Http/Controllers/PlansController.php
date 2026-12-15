<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Resources\BillingOverviewResource;
use App\Models\User;
use App\Queries\PlanCatalogue;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The Plans & upgrade screen.
 *
 * It is open to every signed-in learner, including one whose trial has ended,
 * because it is the calm way back into Premium. While no plan is active
 * Premium is not on sale, so a learner is sent home and only an admin — who
 * can turn a plan on — still sees the screen.
 */
final class PlansController extends Controller
{
    public function __invoke(Request $request, PlanCatalogue $catalogue): Response|RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        if (! $catalogue->offered() && ! $user->role->isAdmin()) {
            return redirect()
                ->route('home')
                ->with('error', 'Premium is not available right now. Please check back soon.');
        }

        return Inertia::render(
            'billing/Plans',
            (new BillingOverviewResource($user, $catalogue))->resolve(),
        );
    }
}
