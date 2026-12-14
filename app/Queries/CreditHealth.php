<?php

declare(strict_types=1);

namespace App\Queries;

use App\Enums\FinancialDirection;
use App\Enums\FinancialTransactionType;
use App\Models\CreditGrant;
use App\Models\DailyFinancial;
use App\Models\FinancialTransaction;
use App\Support\NumericString;
use Carbon\CarbonImmutable;

/**
 * Credit health: how many credits were granted, drawn and left to expire
 * (breakage), and what the top-ups sold for.
 *
 * The movement figures come from `daily_financials`, so they agree with the
 * finance dashboard. The outstanding balance is read live from the grants that
 * have not expired, because it is a present state rather than a past day.
 */
final readonly class CreditHealth
{
    /**
     * @return array{
     *     granted: numeric-string,
     *     used: numeric-string,
     *     expired: numeric-string,
     *     outstanding: numeric-string,
     *     topup_revenue_cents: int,
     *     topups_sold: int,
     *     breakage_rate: float
     * }
     */
    public function summary(CarbonImmutable $from, CarbonImmutable $to): array
    {
        $granted = '0.000000';
        $used = '0.000000';
        $expired = '0.000000';

        DailyFinancial::query()
            ->betweenDates($from, $to)
            ->get(['credits_granted', 'credits_used', 'credits_expired'])
            ->each(function (DailyFinancial $row) use (&$granted, &$used, &$expired): void {
                $granted = bcadd($granted, NumericString::of($row->credits_granted), 6);
                $used = bcadd($used, NumericString::of($row->credits_used), 6);
                $expired = bcadd($expired, NumericString::of($row->credits_expired), 6);
            });

        $topups = FinancialTransaction::query()
            ->where('type', FinancialTransactionType::Topup->value)
            ->where('direction', FinancialDirection::Income->value)
            ->whereBetween('occurred_at', [$from, $to]);

        return [
            'granted' => $granted,
            'used' => $used,
            'expired' => $expired,
            'outstanding' => $this->outstanding(),
            'topup_revenue_cents' => (int) $topups->sum('amount_cents'),
            'topups_sold' => $topups->count(),
            'breakage_rate' => $this->breakageRate($granted, $expired),
        ];
    }

    /**
     * Credits still spendable across every account right now.
     *
     * @return numeric-string
     */
    private function outstanding(): string
    {
        $total = '0.000000';

        CreditGrant::query()
            ->spendable()
            ->get(['credits_remaining'])
            ->each(function (CreditGrant $grant) use (&$total): void {
                $total = bcadd($total, NumericString::of($grant->credits_remaining), 6);
            });

        return NumericString::of($total);
    }

    /**
     * @param  numeric-string  $granted
     * @param  numeric-string  $expired
     */
    private function breakageRate(string $granted, string $expired): float
    {
        if (bccomp($granted, '0', 6) <= 0) {
            return 0.0;
        }

        return (float) bcdiv($expired, $granted, 4);
    }
}
