<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\PlanFeature;
use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Queries\PlanCatalogue;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * The Plans screen: the catalogue, the agreement state, the trial the learner
 * may start, and the subscription they already hold.
 *
 * Payload shape lives here, so the controller and the page never each decide
 * what a plan is called.
 */
final class BillingOverviewResource extends JsonResource
{
    public function __construct(User $user, private readonly PlanCatalogue $catalogue)
    {
        parent::__construct($user);
    }

    /**
     * @return array{
     *     offered: bool,
     *     plans: list<array{value: string, name: string, label: string|null, description: string|null, price: string, credits: int, credit_value: string, configured: bool, current: bool, scheduled: bool, features: list<string>}>,
     *     common_features: list<string>,
     *     agreement: array{version: string, accepted: bool},
     *     trial: array{available: bool, used: bool, on_trial: bool, ends_at: string|null, days: int, credits: int},
     *     subscription: array{subscribed: bool, on_trial: bool, on_grace_period: bool, ends_at: string|null, current_plan: string|null, scheduled_plan: string|null},
     *     premium: bool
     * }
     */
    public function toArray(Request $request): array
    {
        /** @var User $user */
        $user = $this->resource;

        $subscription = $user->subscription('default');
        $currentPlan = $user->currentPlan();
        $scheduledPlan = $user->scheduledPlan();
        $offered = $this->catalogue->offered();

        return [
            'offered' => $offered,
            'plans' => array_map(
                fn (SubscriptionPlan $plan): array => [
                    'value' => $plan->slug,
                    'name' => $plan->name,
                    'label' => $plan->label,
                    'description' => $plan->description,
                    'price' => $plan->formattedPrice(),
                    'credits' => $plan->credits,
                    'credit_value' => $plan->credit_value,
                    'configured' => $plan->isConfigured(),
                    'current' => $currentPlan !== null && $currentPlan->is($plan),
                    'scheduled' => $scheduledPlan !== null && $scheduledPlan->is($plan),
                    'features' => array_values($plan->features
                        ->map(fn (PlanFeature $feature): string => $feature->body)
                        ->all()),
                ],
                array_values($this->catalogue->activePlans()->all()),
            ),
            'common_features' => $this->catalogue->commonBenefitBodies(),
            'agreement' => [
                'version' => (string) config('billing.agreement_version'),
                'accepted' => $user->hasAcceptedCurrentAgreement(),
            ],
            'trial' => [
                'available' => $offered && $user->canStartTrial(),
                'used' => $user->hasUsedTrial(),
                'on_trial' => $user->onGenericTrial(),
                'ends_at' => $user->trial_ends_at?->toIso8601String(),
                'days' => (int) config('billing.trial.days'),
                'credits' => (int) config('billing.trial.credits'),
            ],
            'subscription' => [
                'subscribed' => $user->subscribed('default'),
                'on_trial' => $user->onGenericTrial(),
                'on_grace_period' => $subscription?->onGracePeriod() ?? false,
                'ends_at' => $subscription?->ends_at?->toIso8601String(),
                'current_plan' => $currentPlan?->slug,
                'scheduled_plan' => $scheduledPlan instanceof SubscriptionPlan
                    ? $scheduledPlan->slug
                    : $user->pending_plan,
            ],
            'premium' => $user->hasPremiumAccess(),
        ];
    }
}
