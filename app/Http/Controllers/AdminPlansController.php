<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\Admin\CreateSubscriptionPlan;
use App\Actions\Admin\DeleteSubscriptionPlan;
use App\Actions\Admin\SetSubscriptionPlanActive;
use App\Actions\Admin\UpdateCommonBenefits;
use App\Actions\Admin\UpdateSubscriptionPlan;
use App\Http\Requests\Admin\SetSubscriptionPlanActiveRequest;
use App\Http\Requests\Admin\StoreSubscriptionPlanRequest;
use App\Http\Requests\Admin\UpdateCommonBenefitsRequest;
use App\Http\Requests\Admin\UpdateSubscriptionPlanRequest;
use App\Http\Resources\PlanAdminResource;
use App\Jobs\MovePlanSubscribersToCurrentPrice;
use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Queries\PlanCatalogue;
use App\Queries\PlanPriceMoves;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The admin Plans screen: the whole catalogue, switches, and the shared
 * benefits block.
 *
 * Every rule that decides whether a change is allowed lives in the action it
 * belongs to; this is the request-to-action hop, plus one redirect back with a
 * calm message so the switch and the form explain themselves.
 */
final class AdminPlansController extends Controller
{
    public function index(Request $request, PlanCatalogue $catalogue, PlanPriceMoves $moves): Response
    {
        $plans = SubscriptionPlan::query()
            ->inCatalogueOrder()
            ->with(['features', 'prices'])
            ->get();

        return Inertia::render('admin/Plans', [
            'plans' => $plans
                ->map(fn (SubscriptionPlan $plan): array => (new PlanAdminResource($plan, $catalogue, $moves))->resolve($request))
                ->all(),
            'commonFeatures' => $catalogue->commonBenefitBodies(),
            'offered' => $catalogue->offered(),
        ]);
    }

    public function store(
        StoreSubscriptionPlanRequest $request,
        CreateSubscriptionPlan $create,
    ): RedirectResponse {
        /** @var User $actor */
        $actor = $request->user();

        $plan = $create->handle($actor, $request->planAttributes(), $request->featureBodies());

        return redirect()
            ->route('admin.plans.index')
            ->with('success', $plan->name.' is in the catalogue, deactivated. Turn it on when you are ready to sell it.');
    }

    public function update(
        UpdateSubscriptionPlanRequest $request,
        UpdateSubscriptionPlan $update,
        SubscriptionPlan $plan,
    ): RedirectResponse {
        /** @var User $actor */
        $actor = $request->user();

        $update->handle($actor, $plan, $request->planAttributes(), $request->featureBodies());

        return redirect()
            ->route('admin.plans.index')
            ->with('success', $plan->name.' has been updated.');
    }

    public function setActive(
        SetSubscriptionPlanActiveRequest $request,
        SetSubscriptionPlanActive $setActive,
        SubscriptionPlan $plan,
    ): RedirectResponse {
        /** @var User $actor */
        $actor = $request->user();

        $active = $request->isActive();

        $setActive->handle($actor, $plan, $active);

        return redirect()
            ->route('admin.plans.index')
            ->with('success', $active ? $plan->name.' is now on sale.' : $plan->name.' has been deactivated.');
    }

    public function syncPrice(SubscriptionPlan $plan): RedirectResponse
    {
        MovePlanSubscribersToCurrentPrice::dispatch($plan->id);

        return redirect()
            ->route('admin.plans.index')
            ->with('success', $plan->name.' price sync has been queued.');
    }

    public function destroy(Request $request, DeleteSubscriptionPlan $delete, SubscriptionPlan $plan): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        $name = $plan->name;

        $delete->handle($actor, $plan);

        return redirect()
            ->route('admin.plans.index')
            ->with('success', $name.' has been deleted.');
    }

    public function updateCommonBenefits(
        UpdateCommonBenefitsRequest $request,
        UpdateCommonBenefits $update,
    ): RedirectResponse {
        /** @var User $actor */
        $actor = $request->user();

        $update->handle($actor, $request->benefitBodies());

        return redirect()
            ->route('admin.plans.index')
            ->with('success', 'The shared benefits have been saved.');
    }
}
