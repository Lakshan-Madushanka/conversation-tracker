<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\Billing\CancelSubscription;
use App\Actions\Billing\ChangePlan;
use App\Actions\Billing\ResumeSubscription;
use App\Http\Requests\Billing\ChangePlanRequest;
use App\Models\SubscriptionPlan;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * The three changes an active subscriber can make: move plan, cancel at
 * renewal, and undo that cancellation.
 */
final class SubscriptionController extends Controller
{
    public function update(
        ChangePlanRequest $request,
        ChangePlan $changePlan,
    ): RedirectResponse {
        /** @var User $user */
        $user = $request->user();

        /** @var SubscriptionPlan $plan */
        $plan = SubscriptionPlan::query()
            ->where('slug', (string) $request->validated('plan'))
            ->sole();

        $changePlan->handle($user, $plan);

        return redirect()
            ->route('plans.index')
            ->with('success', 'Your plan has been updated.');
    }

    public function cancel(
        Request $request,
        CancelSubscription $cancelSubscription,
    ): RedirectResponse {
        /** @var User $user */
        $user = $request->user();

        $cancelSubscription->handle($user);

        return redirect()
            ->route('plans.index')
            ->with('success', 'Your subscription will end when the current period does.');
    }

    public function resume(
        Request $request,
        ResumeSubscription $resumeSubscription,
    ): RedirectResponse {
        /** @var User $user */
        $user = $request->user();

        $resumeSubscription->handle($user);

        return redirect()
            ->route('plans.index')
            ->with('success', 'Your subscription will continue.');
    }
}
