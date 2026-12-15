<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Enums\SubscriberStatus;
use App\Models\CreditGrant;
use App\Models\FinancialTransaction;
use App\Models\SubscriptionPlan;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Collection;
use Laravel\Cashier\Subscription;

/**
 * The subscriber detail dialog for one account: identity, the derived Premium
 * status, lifetime billing totals, and the three billing timelines.
 *
 * The payload arrives already read — SubscriberDetail gathered the ledger, the
 * grants, the subscription rows, and the plan names for their prices. This
 * class only shapes them, and the key set is deliberately closed: a learner's
 * sessions, mistakes and progress never appear here.
 */
final class SubscriberDetailResource extends JsonResource
{
    /**
     * @param  array{transactions: Collection<int, FinancialTransaction>, grants: Collection<int, CreditGrant>, subscriptions: Collection<int, Subscription>, lifetime: array{gross_cents: int, refund_cents: int, fee_cents: int, net_cents: int}, credit_balance: string, plans: Collection<int, SubscriptionPlan>}  $detail
     */
    public function __construct(User $user, private readonly array $detail)
    {
        parent::__construct($user);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var User $user */
        $user = $this->resource;

        $now = CarbonImmutable::now();
        $effective = $this->detail['subscriptions']->first();
        $status = $this->status($user, $effective, $now);
        $byPrice = $this->detail['plans']->filter(
            static fn (SubscriptionPlan $plan): bool => $plan->stripePriceId() !== null
        )->keyBy('stripe_price_id');
        $bySlug = $this->detail['plans']->keyBy('slug');
        $scheduled = $user->pending_plan === null ? null : $bySlug->get($user->pending_plan);
        $currentPlan = $effective instanceof Subscription
            ? $byPrice->get((string) $effective->stripe_price)
            : null;

        return [
            'id' => (int) $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'created_at' => $user->created_at?->toIso8601String(),
            'status' => $status->value,
            'status_label' => $status->label(),
            'plan' => $this->shapePlan($currentPlan),
            'scheduled_plan' => $this->shapePlan($scheduled),
            'trial' => [
                'used_at' => $user->trial_used_at?->toIso8601String(),
                'ends_at' => $user->trial_ends_at?->toIso8601String(),
                'running' => $user->trial_ends_at !== null && $user->trial_ends_at->greaterThan($now),
            ],
            'lifetime' => $this->detail['lifetime'],
            'credit_balance' => $this->detail['credit_balance'],
            'subscriptions' => $this->detail['subscriptions']
                ->map(fn (Subscription $subscription): array => [
                    'id' => (int) $subscription->id,
                    'stripe_status' => (string) $subscription->stripe_status,
                    'plan' => $this->shapePlan($byPrice->get((string) $subscription->stripe_price)),
                    'trial_ends_at' => $subscription->trial_ends_at?->toIso8601String(),
                    'ends_at' => $subscription->ends_at?->toIso8601String(),
                    'started_at' => $subscription->created_at?->toIso8601String(),
                ])
                ->all(),
            'transactions' => $this->detail['transactions']
                ->map(fn (FinancialTransaction $transaction): array => [
                    'id' => (int) $transaction->id,
                    'type' => $transaction->type->value,
                    'type_label' => $transaction->type->label(),
                    'direction' => $transaction->direction->value,
                    'amount_cents' => $transaction->amount_cents,
                    'plan' => $transaction->plan,
                    'stripe_ref' => $transaction->stripe_ref,
                    'occurred_at' => $transaction->occurred_at->toIso8601String(),
                ])
                ->all(),
            'grants' => $this->detail['grants']
                ->map(fn (CreditGrant $grant): array => [
                    'id' => (int) $grant->id,
                    'type' => $grant->type->value,
                    'type_label' => $grant->type->label(),
                    'credits' => $grant->credits,
                    'credits_remaining' => $grant->credits_remaining,
                    'expires_at' => $grant->expires_at->toIso8601String(),
                ])
                ->all(),
        ];
    }

    /**
     * @return array{slug: string, name: string}|null
     */
    private function shapePlan(mixed $plan): ?array
    {
        return $plan instanceof SubscriptionPlan
            ? ['slug' => $plan->slug, 'name' => $plan->name]
            : null;
    }

    private function status(User $user, ?Subscription $effective, CarbonImmutable $now): SubscriberStatus
    {
        $status = SubscriberStatus::fromState(
            $effective instanceof Subscription ? (string) $effective->stripe_status : null,
            $effective instanceof Subscription ? $effective->ends_at : null,
            $now,
        );

        if ($status === SubscriberStatus::Ended && $user->trial_ends_at !== null && $user->trial_ends_at->greaterThan($now)) {
            return SubscriberStatus::Trial;
        }

        return $status;
    }
}
