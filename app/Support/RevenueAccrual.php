<?php

declare(strict_types=1);

namespace App\Support;

use App\Enums\FinancialTransactionType;
use App\Models\FinancialTransaction;
use Carbon\CarbonImmutable;

/**
 * Spreads a subscription payment across the days it covers.
 *
 * Income is accrued, not recognised as cash on the day Stripe charged: a
 * monthly plan earns one day's share per day. Top-ups, refunds and fees are
 * recognised on the day they occurred. The last day carries the rounding
 * remainder, so the daily shares always add back up to the payment.
 */
final readonly class RevenueAccrual
{
    /** The income, refund or fee this transaction contributes to one date. */
    public function centsForDate(FinancialTransaction $transaction, CarbonImmutable $date): int
    {
        $day = $date->startOfDay();

        if ($transaction->type !== FinancialTransactionType::SubscriptionPayment) {
            return $transaction->occurred_at->toImmutable()->startOfDay()->equalTo($day)
                ? $transaction->amount_cents
                : 0;
        }

        [$start, $end] = $this->period($transaction);

        if ($day->lt($start) || $day->gte($end)) {
            return 0;
        }

        $days = (int) $start->diffInDays($end);

        if ($days <= 0) {
            return $day->equalTo($start) ? $transaction->amount_cents : 0;
        }

        $base = intdiv($transaction->amount_cents, $days);
        $lastDay = $end->subDay();

        return $day->equalTo($lastDay)
            ? $transaction->amount_cents - $base * ($days - 1)
            : $base;
    }

    /**
     * The window a payment covers, falling back to the day it occurred when
     * the webhook did not name one.
     *
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}
     */
    public function period(FinancialTransaction $transaction): array
    {
        $start = $transaction->meta['period_start'] ?? null;
        $end = $transaction->meta['period_end'] ?? null;

        if (is_string($start) && is_string($end)) {
            $from = CarbonImmutable::parse($start)->startOfDay();
            $to = CarbonImmutable::parse($end)->startOfDay();

            if ($to->gt($from)) {
                return [$from, $to];
            }
        }

        $day = $transaction->occurred_at->toImmutable()->startOfDay();

        return [$day, $day->addDay()];
    }
}
