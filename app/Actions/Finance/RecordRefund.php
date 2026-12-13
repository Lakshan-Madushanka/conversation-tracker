<?php

declare(strict_types=1);

namespace App\Actions\Finance;

use App\Enums\FinancialTransactionType;
use App\Models\FinancialTransaction;
use App\Queries\OriginalPayment;

/**
 * Records a refund as outcome money on the day it succeeded.
 *
 * The refund id is the Stripe reference, so a repeated delivery writes
 * nothing. The learner and plan come from the payment that is being refunded,
 * which keeps the refund attributed without trusting the refund payload alone.
 */
final readonly class RecordRefund
{
    public function __construct(
        private RecordFinancialTransaction $record,
        private OriginalPayment $originalPayment,
    ) {}

    /** @param  array<string, mixed>  $refund */
    public function handle(array $refund): ?FinancialTransaction
    {
        $refundId = isset($refund['id']) && is_string($refund['id']) ? $refund['id'] : null;
        $amountCents = isset($refund['amount']) ? (int) $refund['amount'] : 0;
        $status = isset($refund['status']) && is_string($refund['status']) ? $refund['status'] : 'succeeded';

        if ($refundId === null || $amountCents <= 0 || $status !== 'succeeded') {
            return null;
        }

        $paymentIntent = isset($refund['payment_intent']) && is_string($refund['payment_intent'])
            ? $refund['payment_intent']
            : null;
        $chargeId = isset($refund['charge']) && is_string($refund['charge']) ? $refund['charge'] : null;
        $original = $this->originalPayment->find($paymentIntent, $chargeId);

        return $this->record->handle(
            type: FinancialTransactionType::Refund,
            amountCents: $amountCents,
            stripeRef: $refundId,
            user: $original?->user,
            plan: $original?->plan,
            meta: array_filter([
                'charge_id' => $chargeId,
                'payment_intent' => $paymentIntent,
                'reason' => isset($refund['reason']) && is_string($refund['reason']) ? $refund['reason'] : null,
            ], static fn (mixed $value): bool => $value !== null),
        );
    }
}
