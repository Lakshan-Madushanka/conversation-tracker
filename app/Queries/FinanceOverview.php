<?php

declare(strict_types=1);

namespace App\Queries;

use App\Models\DailyFinancial;
use App\Models\SubscriptionPlan;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Laravel\Cashier\Subscription;

/**
 * The finance dashboard: the day's totals, a short trend and the two
 * subscription measures the operator watches.
 *
 * Every figure comes from `daily_financials`, the nightly statement, so the
 * dashboard and the margin reports always agree. A range that the aggregate
 * has not covered yet reads zero rather than inventing a figure from the raw
 * ledgers.
 *
 * @phpstan-type Totals array{
 *     income_cents: int,
 *     ai_cost_cents: int,
 *     platform_charge_cents: int,
 *     stripe_fee_cents: int,
 *     refund_cents: int,
 *     outcome_cents: int,
 *     net_cents: int,
 *     trial_ai_cost_cents: int
 * }
 */
final readonly class FinanceOverview
{
    /**
     * @return Totals
     */
    public function totals(CarbonImmutable $from, CarbonImmutable $to): array
    {
        $query = fn () => DailyFinancial::query()->betweenDates($from, $to);

        $income = (int) $query()->sum('income_cents');
        $aiCost = (int) $query()->sum('ai_cost_cents');
        $platform = (int) $query()->sum('platform_charge_cents');
        $fees = (int) $query()->sum('stripe_fee_cents');
        $refunds = (int) $query()->sum('refund_cents');
        $trialCost = (int) $query()->sum('trial_ai_cost_cents');

        $outcome = $aiCost + $fees + $refunds;

        return [
            'income_cents' => $income,
            'ai_cost_cents' => $aiCost,
            'platform_charge_cents' => $platform,
            'stripe_fee_cents' => $fees,
            'refund_cents' => $refunds,
            'outcome_cents' => $outcome,
            'net_cents' => $income - $outcome,
            'trial_ai_cost_cents' => $trialCost,
        ];
    }

    /**
     * Income, outcome and net for each recent day, week or month, oldest first.
     *
     * @return list<array{label: string, income_cents: int, outcome_cents: int, net_cents: int}>
     */
    public function series(string $period, CarbonImmutable $now): array
    {
        $starts = match ($period) {
            'week' => $this->starts($now->startOfWeek(), 8, 'week'),
            'month' => $this->starts($now->startOfMonth(), 12, 'month'),
            default => $this->starts($now->startOfDay(), 14, 'day'),
        };

        $rows = DailyFinancial::query()
            ->betweenDates($starts[0], $now)
            ->get(['date', 'income_cents', 'ai_cost_cents', 'stripe_fee_cents', 'refund_cents']);

        $series = [];

        foreach ($starts as $index => $start) {
            $end = $starts[$index + 1] ?? $now->addDay();

            $income = 0;
            $outcome = 0;

            foreach ($rows as $row) {
                $date = $row->date;

                if ($date->lessThan($start) || ! $date->lessThan($end)) {
                    continue;
                }

                $income += $row->income_cents;
                $outcome += $row->ai_cost_cents + $row->stripe_fee_cents + $row->refund_cents;
            }

            $series[] = [
                'label' => $this->label($start, $period),
                'income_cents' => $income,
                'outcome_cents' => $outcome,
                'net_cents' => $income - $outcome,
            ];
        }

        return $series;
    }

    /**
     * The subscription side of the business: recurring revenue, paying
     * accounts, and how many trials became subscriptions.
     *
     * @return array{
     *     mrr_cents: int,
     *     active_subscribers: int,
     *     on_trial: int,
     *     trials_started: int,
     *     trials_converted: int,
     *     conversion_rate: float
     * }
     */
    public function subscriptions(CarbonImmutable $now): array
    {
        /** @var Collection<int, Subscription> $active */
        $active = Subscription::query()
            ->whereIn('stripe_status', ['active', 'trialing'])
            ->where(fn ($query) => $query
                ->whereNull('ends_at')
                ->orWhere('ends_at', '>', $now))
            ->get();

        $mrr = 0;
        $plansByPrice = SubscriptionPlan::query()
            ->whereNotNull('stripe_price_id')
            ->get()
            ->keyBy('stripe_price_id');

        foreach ($active as $subscription) {
            $plan = $plansByPrice->get((string) $subscription->stripe_price);
            $mrr += $plan instanceof SubscriptionPlan ? $plan->price_cents : 0;
        }

        $trialled = User::query()
            ->where(fn ($query) => $query
                ->whereNotNull('trial_used_at')
                ->orWhereNotNull('trial_ends_at'))
            ->count();

        $converted = User::query()
            ->where(fn ($query) => $query
                ->whereNotNull('trial_used_at')
                ->orWhereNotNull('trial_ends_at'))
            ->whereHas('subscriptions')
            ->count();

        return [
            'mrr_cents' => $mrr,
            'active_subscribers' => $active->pluck('user_id')->unique()->count(),
            'on_trial' => User::query()
                ->where('trial_ends_at', '>', $now)
                ->count(),
            'trials_started' => $trialled,
            'trials_converted' => $converted,
            'conversion_rate' => $trialled === 0 ? 0.0 : $converted / $trialled,
        ];
    }

    /**
     * @return list<CarbonImmutable>
     */
    private function starts(CarbonImmutable $anchor, int $count, string $unit): array
    {
        $starts = [];

        for ($offset = $count - 1; $offset >= 0; $offset--) {
            $starts[] = match ($unit) {
                'week' => $anchor->subWeeks($offset),
                'month' => $anchor->subMonths($offset),
                default => $anchor->subDays($offset),
            };
        }

        return $starts;
    }

    private function label(CarbonImmutable $start, string $period): string
    {
        return $period === 'month'
            ? $start->format('M Y')
            : $start->format('j M');
    }
}
