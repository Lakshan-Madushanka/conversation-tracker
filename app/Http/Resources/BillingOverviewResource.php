<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Enums\Plan;
use App\Models\User;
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
    public function __construct(User $user)
    {
        parent::__construct($user);
    }

    /**
     * @return array{
     *     plans: list<array{value: string, label: string, price: string, credits: int, credit_value: string, configured: bool, current: bool, scheduled: bool}>,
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

        return [
            'plans' => array_map(
                fn (Plan $plan): array => [
                    'value' => $plan->value,
                    'label' => $plan->label(),
                    'price' => $plan->formattedPrice(),
                    'credits' => $plan->credits(),
                    'credit_value' => $plan->creditValue(),
                    'configured' => $plan->isConfigured(),
                    'current' => $currentPlan === $plan,
                    'scheduled' => $scheduledPlan === $plan,
                ],
                Plan::cases(),
            ),
            'agreement' => [
                'version' => (string) config('billing.agreement_version'),
                'accepted' => $user->hasAcceptedCurrentAgreement(),
            ],
            'trial' => [
                'available' => $user->canStartTrial(),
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
                'current_plan' => $currentPlan?->value,
                'scheduled_plan' => $scheduledPlan?->value,
            ],
            'premium' => $user->hasPremiumAccess(),
        ];
    }
}
