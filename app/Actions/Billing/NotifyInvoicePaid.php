<?php

declare(strict_types=1);

namespace App\Actions\Billing;

use App\Enums\BillingEvent;
use App\Models\FinancialTransaction;
use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Notifications\BillingNotice;
use Carbon\CarbonImmutable;

/**
 * Tells the learner what the invoice Stripe just paid bought them.
 *
 * The first payment opens the plan and every later one renews it. Both facts,
 * the amount and the period it ends on come from the finance row the same
 * webhook wrote, so the notice never re-reads Stripe. An invoice with no plan
 * attached is a one-off charge — a top-up has its own notice — and a zero-sum
 * invoice is not money the learner paid, so neither is announced here.
 */
final readonly class NotifyInvoicePaid
{
    public function handle(User $user, ?FinancialTransaction $payment): void
    {
        if (! $payment instanceof FinancialTransaction || $payment->plan === null) {
            return;
        }

        $started = ($payment->meta['billing_reason'] ?? null) === 'subscription_create';
        $plan = SubscriptionPlan::query()->where('slug', $payment->plan)->first();

        $user->notify(new BillingNotice(
            event: $started ? BillingEvent::SubscriptionStarted : BillingEvent::PaymentReceived,
            renewsAt: $started ? null : $this->periodEnd($payment),
            planName: $plan?->name,
            amountCents: $payment->amount_cents,
        ));
    }

    /**
     * The paid period ends on the day the next renewal is taken, which the
     * finance row already carries.
     */
    private function periodEnd(FinancialTransaction $payment): ?CarbonImmutable
    {
        $end = $payment->meta['period_end'] ?? null;

        return is_string($end) ? CarbonImmutable::parse($end) : null;
    }
}
