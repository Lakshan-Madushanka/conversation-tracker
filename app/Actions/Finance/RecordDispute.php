<?php

declare(strict_types=1);

namespace App\Actions\Finance;

use App\Enums\FinancialTransactionType;
use App\Models\FinancialTransaction;
use App\Queries\OriginalPayment;

/**
 * Records a dispute as outcome money the moment Stripe opens it.
 *
 * A dispute is not a refund yet: Stripe withdraws the amount while it reviews
 * the case. If it is later refunded or reversed, that arrives as its own
 * transaction, and history is never rewritten here.
 */
final readonly class RecordDispute
{
    public function __construct(
        private RecordFinancialTransaction $record,
        private OriginalPayment $originalPayment,
    ) {}

    /** @param  array<string, mixed>  $dispute */
    public function handle(array $dispute): ?FinancialTransaction
    {
        $disputeId = isset($dispute['id']) && is_string($dispute['id']) ? $dispute['id'] : null;
        $amountCents = isset($dispute['amount']) ? (int) $dispute['amount'] : 0;

        if ($disputeId === null || $amountCents <= 0) {
            return null;
        }

        $paymentIntent = isset($dispute['payment_intent']) && is_string($dispute['payment_intent'])
            ? $dispute['payment_intent']
            : null;
        $chargeId = isset($dispute['charge']) && is_string($dispute['charge']) ? $dispute['charge'] : null;
        $original = $this->originalPayment->find(null, $chargeId);

        return $this->record->handle(
            type: FinancialTransactionType::Dispute,
            amountCents: $amountCents,
            stripeRef: $disputeId,
            user: $original?->user,
            plan: $original?->plan,
            meta: array_filter([
                'charge_id' => $chargeId,
                'payment_intent' => $paymentIntent,
                'reason' => isset($dispute['reason']) && is_string($dispute['reason']) ? $dispute['reason'] : null,
                'status' => isset($dispute['status']) && is_string($dispute['status']) ? $dispute['status'] : null,
            ], static fn (mixed $value): bool => $value !== null),
        );
    }
}
