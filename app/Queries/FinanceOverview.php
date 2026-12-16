<?php

declare(strict_types=1);

namespace App\Queries;

use App\Models\DailyFinancial;
use App\Models\DailySubscriptionSnapshot;
use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Support\FinanceRange;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Laravel\Cashier\Subscription;

/**
 * The finance dashboard: the range's totals, its trend buckets, and the
 * subscription measures the operator watches.
 *
 * Every money figure comes from `daily_financials`, the nightly statement, so
 * the dashboard and the margin reports always agree. Subscription history
 * comes from `daily_subscription_snapshots`; a range that includes today uses
 * live values for today because its snapshot is written overnight.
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
     * Income, outcome and net for each bucket in the range, oldest first.
     * Buckets that have not started yet are left out.
     *
     * @return list<array{key: string, label: string, income_cents: int, outcome_cents: int, net_cents: int}>
     */
    public function series(FinanceRange $range, CarbonImmutable $today): array
    {
        $bucketStarts = $today->startOfDay();
        $buckets = array_values(array_filter(
            $range->buckets(),
            static fn (array $bucket): bool => $bucket['start']->lessThanOrEqualTo($bucketStarts),
        ));

        if ($buckets === []) {
            return [];
        }

        $rows = DailyFinancial::query()
            ->betweenDates($range->from, $range->to)
            ->get(['date', 'income_cents', 'ai_cost_cents', 'stripe_fee_cents', 'refund_cents']);

        $incomeSums = array_fill(0, count($buckets), 0);
        $outcomeSums = array_fill(0, count($buckets), 0);

        foreach ($rows as $row) {
            $date = $row->date;

            foreach ($buckets as $index => $bucket) {
                if ($date->lessThan($bucket['start'])) {
                    break;
                }

                if ($date->greaterThan($bucket['end'])) {
                    continue;
                }

                $incomeSums[$index] += $row->income_cents;
                $outcomeSums[$index] += $row->ai_cost_cents + $row->stripe_fee_cents + $row->refund_cents;
                break;
            }
        }

        $series = [];

        foreach ($buckets as $index => $bucket) {
            $series[] = [
                'key' => $bucket['key'],
                'label' => $bucket['label'],
                'income_cents' => $incomeSums[$index],
                'outcome_cents' => $outcomeSums[$index],
                'net_cents' => $incomeSums[$index] - $outcomeSums[$index],
            ];
        }

        return $series;
    }

    /**
     * The subscription side of the business for the range: MRR, paying
     * accounts and accounts on trial as of the range end, and trial flow
     * within the range.
     *
     * @return array{
     *     mrr_cents: int,
     *     active_subscribers: int,
     *     on_trial: int,
     *     trials_started: int,
     *     trials_converted: int,
     *     conversion_rate: float,
     *     as_of: string,
     *     history_starts_at: string|null
     * }
     */
    public function subscriptions(FinanceRange $range, CarbonImmutable $today): array
    {
        $day = $today->startOfDay();
        $includesToday = $range->to->greaterThanOrEqualTo($day);
        $historyStartsAt = DailySubscriptionSnapshot::query()->orderBy('date')->first()?->date->toDateString();

        if ($includesToday) {
            $live = $this->currentSubscriptions(CarbonImmutable::now());
            $asOf = $day->toDateString();
            $point = [
                'mrr_cents' => $live['mrr_cents'],
                'active_subscribers' => $live['active_subscribers'],
                'on_trial' => $live['on_trial'],
            ];
            $started = $live['trials_started'];
            $converted = $live['trials_converted'];
        } else {
            $asOf = $range->to->toDateString();
            $snapshot = DailySubscriptionSnapshot::query()
                ->whereDate('date', '<=', $asOf)
                ->orderByDesc('date')
                ->first();
            $point = [
                'mrr_cents' => $snapshot->mrr_cents ?? 0,
                'active_subscribers' => $snapshot->active_subscribers ?? 0,
                'on_trial' => $snapshot->on_trial ?? 0,
            ];
            $started = $snapshot->trials_started ?? 0;
            $converted = $snapshot->trials_converted ?? 0;
        }

        $baseline = DailySubscriptionSnapshot::query()
            ->whereDate('date', '<', $range->from->toDateString())
            ->orderByDesc('date')
            ->first();

        $trialsStarted = max(0, $started - ($baseline->trials_started ?? 0));
        $trialsConverted = max(0, $converted - ($baseline->trials_converted ?? 0));

        return [
            ...$point,
            'trials_started' => $trialsStarted,
            'trials_converted' => $trialsConverted,
            'conversion_rate' => $trialsStarted === 0 ? 0.0 : $trialsConverted / $trialsStarted,
            'as_of' => $asOf,
            'history_starts_at' => $historyStartsAt,
        ];
    }

    /**
     * The current live subscription figures, ignoring any range. The range
     * report uses these when the chosen range includes today, and other admin
     * screens use them for today's MRR and headcounts.
     *
     * @return array{
     *     mrr_cents: int,
     *     active_subscribers: int,
     *     on_trial: int,
     *     trials_started: int,
     *     trials_converted: int
     * }
     */
    public function currentSubscriptions(CarbonImmutable $now): array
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

        $trialled = fn () => User::query()
            ->where(fn ($query) => $query
                ->whereNotNull('trial_used_at')
                ->orWhereNotNull('trial_ends_at'));

        return [
            'mrr_cents' => $mrr,
            'active_subscribers' => $active->pluck('user_id')->unique()->count(),
            'on_trial' => User::query()
                ->where('trial_ends_at', '>', $now)
                ->count(),
            'trials_started' => $trialled()->count(),
            'trials_converted' => $trialled()->whereHas('subscriptions')->count(),
        ];
    }
}
