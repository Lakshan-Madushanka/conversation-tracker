<?php

declare(strict_types=1);

namespace App\Support;

use Carbon\CarbonImmutable;
use Laravel\Cashier\Cashier;

/**
 * The one place the app asks Stripe for its balance transactions.
 *
 * A balance transaction is Stripe's cash view of a day: every charge, its fee,
 * every refund and every payout. Reconciliation compares that view with the
 * app's own ledger. The class stays thin so a test can fake it and never reach
 * Stripe.
 */
class StripeBalance
{
    /**
     * Every balance transaction Stripe created in the half-open window.
     *
     * @return list<array<string, mixed>>
     */
    public function transactions(CarbonImmutable $from, CarbonImmutable $to): array
    {
        $transactions = [];

        $page = Cashier::stripe()->balanceTransactions->all([
            'created' => [
                'gte' => $from->getTimestamp(),
                'lt' => $to->getTimestamp(),
            ],
            'limit' => 100,
        ]);

        foreach ($page->autoPagingIterator() as $transaction) {
            $transactions[] = $transaction->toArray();
        }

        return $transactions;
    }
}
