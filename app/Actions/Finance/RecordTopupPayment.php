<?php

declare(strict_types=1);

namespace App\Actions\Finance;

use App\Enums\FinancialTransactionType;
use App\Models\FinancialTransaction;
use App\Models\User;

/**
 * Records the income a completed top-up Checkout session paid.
 *
 * A top-up is recognised on the day it was paid, not accrued, because it buys
 * a batch of credits outright. The session id is the Stripe reference, so a
 * replayed completion writes nothing.
 */
final readonly class RecordTopupPayment
{
    public function __construct(private RecordFinancialTransaction $record) {}

    /** @param  array<string, mixed>  $session */
    public function handle(User $user, array $session): ?FinancialTransaction
    {
        $sessionId = isset($session['id']) && is_string($session['id']) ? $session['id'] : null;
        $amountCents = isset($session['amount_total']) ? (int) $session['amount_total'] : 0;

        if ($sessionId === null || $amountCents <= 0) {
            return null;
        }

        return $this->record->handle(
            type: FinancialTransactionType::Topup,
            amountCents: $amountCents,
            stripeRef: $sessionId,
            user: $user,
            plan: $user->currentPlan()?->value,
            meta: array_filter([
                'payment_intent' => isset($session['payment_intent']) && is_string($session['payment_intent'])
                    ? $session['payment_intent']
                    : null,
                'credits' => (int) config('billing.topup.credits'),
            ], static fn (mixed $value): bool => $value !== null),
        );
    }
}
