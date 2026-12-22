<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\CreditGrant;
use App\Models\FinancialTransaction;
use App\Models\Usage;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Collection;

/**
 * The learner's billing screen: plan and trial state, the credit balance, the
 * recent grants, each AI call's credit spend, and the money the ledger recorded.
 *
 * Credits are shown as credits. The AI cost and platform-charge split stays in
 * the admin reports, because it is the operator's margin rather than something
 * the learner is billed for.
 */
final class BillingHistoryResource extends JsonResource
{
    /**
     * @param  array{balance: numeric-string, subscription: array{plan: string|null, scheduled_plan: string|null, subscribed: bool, on_trial: bool, trial_ends_at: CarbonInterface|null, ends_at: CarbonInterface|null, on_grace_period: bool}, grants: Collection<int, CreditGrant>, usage: Collection<int, Usage>, payments: Collection<int, FinancialTransaction>}  $history
     */
    public function __construct(User $user, private array $history)
    {
        parent::__construct($user);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'currency' => (string) config('billing.currency'),
            'balance' => $this->history['balance'],
            'subscription' => [
                'plan' => $this->history['subscription']['plan'],
                'scheduled_plan' => $this->history['subscription']['scheduled_plan'],
                'subscribed' => $this->history['subscription']['subscribed'],
                'on_trial' => $this->history['subscription']['on_trial'],
                'trial_ends_at' => $this->history['subscription']['trial_ends_at']?->toIso8601String(),
                'ends_at' => $this->history['subscription']['ends_at']?->toIso8601String(),
                'on_grace_period' => $this->history['subscription']['on_grace_period'],
            ],
            'grants' => $this->history['grants']->map(fn (CreditGrant $grant): array => [
                'id' => $grant->id,
                'type' => $grant->type->value,
                'type_label' => $grant->type->label(),
                'credits' => $grant->credits,
                'remaining' => $grant->credits_remaining,
                'expires_at' => $grant->expires_at->toIso8601String(),
                'created_at' => $grant->created_at?->toIso8601String(),
            ])->values()->all(),
            'usage' => $this->history['usage']->map(fn (Usage $usage): array => [
                'id' => $usage->id,
                'feature' => $usage->feature->value,
                'label' => $usage->feature->label(),
                'credits' => $usage->credits_used,
                'created_at' => $usage->created_at?->toIso8601String(),
            ])->values()->all(),
            'payments' => $this->history['payments']->map(fn (FinancialTransaction $payment): array => [
                'id' => $payment->id,
                'type' => $payment->type->value,
                'type_label' => $payment->type->label(),
                'direction' => $payment->direction->value,
                'amount_cents' => $payment->amount_cents,
                'currency' => $payment->currency,
                'plan' => $payment->plan,
                'reference' => $payment->stripe_ref,
                'occurred_at' => $payment->occurred_at->toIso8601String(),
            ])->values()->all(),
            'topup' => [
                'credits' => (int) config('billing.topup.credits'),
                'price_cents' => (int) config('billing.topup.price_cents'),
            ],
        ];
    }
}
