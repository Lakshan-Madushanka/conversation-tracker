<?php

declare(strict_types=1);

namespace App\Queries;

use App\Enums\FinancialDirection;
use App\Models\FinancialTransaction;
use App\Models\Usage;
use App\Models\User;
use App\Support\Money;
use App\Support\NumericString;
use Carbon\CarbonImmutable;

/**
 * The risk list: accounts whose AI use costs more than they pay, and accounts
 * whose recent use jumped far above their own ordinary day.
 *
 * A trial's AI cost is acquisition cost, not a loss, so only a learner who has
 * paid something can appear as negative margin. A spike is measured against
 * the same learner's previous days rather than a global average, so a heavy
 * but steady user is not reported as unusual.
 */
final readonly class FinanceRisk
{
    /**
     * @return list<array{user_id: int, name: string, email: string, revenue_cents: int, ai_cost_cents: int, margin_cents: int}>
     */
    public function negativeMargin(CarbonImmutable $from, CarbonImmutable $to, int $limit = 25): array
    {
        $revenue = [];

        FinancialTransaction::query()
            ->whereNotNull('user_id')
            ->where('direction', FinancialDirection::Income->value)
            ->whereBetween('occurred_at', [$from, $to])
            ->get(['user_id', 'amount_cents'])
            ->each(function (FinancialTransaction $transaction) use (&$revenue): void {
                $key = (int) $transaction->user_id;
                $revenue[$key] = ($revenue[$key] ?? 0) + $transaction->amount_cents;
            });

        if ($revenue === []) {
            return [];
        }

        $cost = [];

        Usage::query()
            ->whereIn('user_id', array_keys($revenue))
            ->whereBetween('created_at', [$from, $to])
            ->get(['user_id', 'ai_charge'])
            ->each(function (Usage $usage) use (&$cost): void {
                $key = (int) $usage->user_id;
                $cost[$key] = bcadd($cost[$key] ?? '0.00000000', NumericString::of($usage->ai_charge), 8);
            });

        $users = User::query()
            ->whereIn('id', array_keys($revenue))
            ->get(['id', 'name', 'email'])
            ->keyBy('id');

        $rows = [];

        foreach ($revenue as $userId => $revenueCents) {
            $costCents = Money::toCents($cost[$userId] ?? '0');

            if ($costCents <= $revenueCents) {
                continue;
            }

            $user = $users->get($userId);

            if (! $user instanceof User) {
                continue;
            }

            $rows[] = [
                'user_id' => $userId,
                'name' => $user->name,
                'email' => $user->email,
                'revenue_cents' => $revenueCents,
                'ai_cost_cents' => $costCents,
                'margin_cents' => $revenueCents - $costCents,
            ];
        }

        usort($rows, static fn (array $left, array $right): int => $left['margin_cents'] <=> $right['margin_cents']);

        return array_slice($rows, 0, $limit);
    }

    /**
     * How many rows the risk list shows for the range, so the overview's
     * attention count and the linked screen always agree.
     */
    public function negativeMarginCount(CarbonImmutable $from, CarbonImmutable $to): int
    {
        return count($this->negativeMargin($from, $to));
    }

    /**
     * @return list<array{user_id: int, name: string, email: string, credits_recent: numeric-string, daily_average: numeric-string, multiple: float}>
     */
    public function usageSpikes(CarbonImmutable $now, int $limit = 25): array
    {
        $recentFrom = $now->subHours(24);
        $baselineFrom = $now->subDays(7);

        $recent = [];
        $baseline = [];

        Usage::query()
            ->where('created_at', '>=', $baselineFrom)
            ->get(['user_id', 'created_at', 'credits_used'])
            ->each(function (Usage $usage) use (&$recent, &$baseline, $recentFrom): void {
                $key = (int) $usage->user_id;
                $credits = NumericString::of($usage->credits_used);

                if ($usage->created_at->greaterThanOrEqualTo($recentFrom)) {
                    $recent[$key] = bcadd($recent[$key] ?? '0.000000', $credits, 6);

                    return;
                }

                $baseline[$key] = bcadd($baseline[$key] ?? '0.000000', $credits, 6);
            });

        if ($recent === []) {
            return [];
        }

        $users = User::query()
            ->whereIn('id', array_keys($recent))
            ->get(['id', 'name', 'email'])
            ->keyBy('id');

        $rows = [];

        foreach ($recent as $userId => $recentCredits) {
            $user = $users->get($userId);

            if (! $user instanceof User) {
                continue;
            }

            // Six complete days before the last 24 hours.
            $dailyAverage = bcdiv($baseline[$userId] ?? '0.000000', '6', 6);

            if (bccomp($recentCredits, '1', 6) <= 0 || bccomp($dailyAverage, '0', 6) === 0) {
                continue;
            }

            $multiple = (float) bcdiv($recentCredits, $dailyAverage, 2);

            if ($multiple < 3.0) {
                continue;
            }

            $rows[] = [
                'user_id' => $userId,
                'name' => $user->name,
                'email' => $user->email,
                'credits_recent' => $recentCredits,
                'daily_average' => $dailyAverage,
                'multiple' => $multiple,
            ];
        }

        usort($rows, static fn (array $left, array $right): int => $right['multiple'] <=> $left['multiple']);

        return array_slice($rows, 0, $limit);
    }
}
