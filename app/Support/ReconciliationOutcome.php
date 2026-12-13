<?php

declare(strict_types=1);

namespace App\Support;

/**
 * What one finance:reconcile run found against Stripe's balance transactions.
 *
 * A clean run has no mismatches: the income, fees and refunds the ledger holds
 * for the day add up to what Stripe reported. Anything else is listed for the
 * command output, the admin alert and the audit row.
 */
final readonly class ReconciliationOutcome
{
    /**
     * @param  list<string>  $mismatches  one plain sentence per difference
     */
    public function __construct(
        public bool $failed = false,
        public ?string $failure = null,
        public int $stripeIncomeCents = 0,
        public int $stripeFeeCents = 0,
        public int $stripeRefundCents = 0,
        public int $recordedIncomeCents = 0,
        public int $recordedFeeCents = 0,
        public int $recordedRefundCents = 0,
        public array $mismatches = [],
    ) {}

    public function isClean(): bool
    {
        return ! $this->failed && $this->mismatches === [];
    }
}
