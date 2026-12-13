<?php

declare(strict_types=1);

namespace App\Queries;

use App\Models\FinancialTransaction;

/**
 * Finds the income row a later refund or dispute belongs to.
 *
 * A refund and a dispute both name the payment intent or the charge, not the
 * learner. Reading the original transaction lets the outcome inherit its
 * learner and plan, so a refund is never reported against nobody.
 */
final readonly class OriginalPayment
{
    public function find(?string $paymentIntent, ?string $chargeId): ?FinancialTransaction
    {
        if ($paymentIntent === null && $chargeId === null) {
            return null;
        }

        return FinancialTransaction::query()
            ->whereIn('type', ['subscription_payment', 'topup'])
            ->where(function ($query) use ($paymentIntent, $chargeId): void {
                if ($paymentIntent !== null) {
                    $query->orWhere('meta->payment_intent', $paymentIntent);
                }

                if ($chargeId !== null) {
                    $query->orWhere('meta->charge_id', $chargeId);
                }
            })
            ->latest('id')
            ->first();
    }
}
