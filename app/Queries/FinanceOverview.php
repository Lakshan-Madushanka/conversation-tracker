<?php

declare(strict_types=1);

namespace App\Queries;

use App\Models\DailySubscriptionSnapshot;
use App\Models\User;
use App\Support\FinanceRange;
use App\Support\Money;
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
 *     trial_ai_cost_cents: int,
 *     trial_ai_cost_dollars: numeric-string,
 *     ai_cost_dollars: numeric-string,
 *     outcome_dollars: numeric-string,
 *     net_dollars: numeric-string,
 *     trial_credits_used: numeric-string
 * }
 */
final readonly class FinanceOverview
{
    public function __construct(private PlanPriceLookup $lookup, private FinanceStatement $statement) {}

    /**
     * @return Totals
     */
    public function totals(CarbonImmutable $from, CarbonImmutable $to): array
    {
        $rows = $this->statement->rows($from, $to);
        $income = (int) $rows->sum('income_cents');
        $aiCost = (int) $rows->sum('ai_cost_cents');
        $platform = (int) $rows->sum('platform_charge_cents');
        $fees = (int) $rows->sum('stripe_fee_cents');
        $refunds = (int) $rows->sum('refund_cents');
        $trialCost = (int) $rows->sum('trial_ai_cost_cents');

        $outcome = $aiCost + $fees + $refunds;
        $adjustments = $this->statement->displayAdjustments($rows, $from, $to);
        $adjustment = $this->sumAdjustments($adjustments, $from, $to);

        return [
            'income_cents' => $income,
            'ai_cost_cents' => $aiCost,
            'platform_charge_cents' => $platform,
            'stripe_fee_cents' => $fees,
            'refund_cents' => $refunds,
            'outcome_cents' => $outcome,
            'net_cents' => $income - $outcome,
            'trial_ai_cost_cents' => $trialCost,
            'trial_ai_cost_dollars' => bcadd(Money::toDollars($trialCost), $adjustment['trial'], 8),
            'ai_cost_dollars' => bcadd(Money::toDollars($aiCost), $adjustment['ai'], 8),
            'outcome_dollars' => bcadd(Money::toDollars($outcome), $adjustment['ai'], 8),
            'net_dollars' => bcsub(Money::toDollars($income - $outcome), $adjustment['ai'], 8),
            'trial_credits_used' => $adjustment['credits'],
        ];
    }

    /**
     * Income, outcome and net for each bucket in the range, oldest first.
     * Buckets that have not started yet are left out.
     *
     * @return list<array{key: string, label: string, income_cents: int, outcome_cents: int, net_cents: int, trial_ai_cost_cents: int, trial_ai_cost_dollars: numeric-string, outcome_dollars: numeric-string, net_dollars: numeric-string}>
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

        $rows = $this->statement->rows($range->from, $range->to);

        $incomeSums = array_fill(0, count($buckets), 0);
        $outcomeSums = array_fill(0, count($buckets), 0);
        $trialSums = array_fill(0, count($buckets), 0);
        $adjustments = $this->statement->displayAdjustments($rows, $range->from, $range->to);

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
                $trialSums[$index] += $row->trial_ai_cost_cents;
                break;
            }
        }

        $series = [];

        foreach ($buckets as $index => $bucket) {
            $adjustment = $this->sumAdjustments($adjustments, $bucket['start'], $bucket['end']);
            $series[] = [
                'key' => $bucket['key'],
                'label' => $bucket['label'],
                'income_cents' => $incomeSums[$index],
                'outcome_cents' => $outcomeSums[$index],
                'net_cents' => $incomeSums[$index] - $outcomeSums[$index],
                'trial_ai_cost_cents' => $trialSums[$index],
                'trial_ai_cost_dollars' => bcadd(Money::toDollars($trialSums[$index]), $adjustment['trial'], 8),
                'outcome_dollars' => bcadd(Money::toDollars($outcomeSums[$index]), $adjustment['ai'], 8),
                'net_dollars' => bcsub(Money::toDollars($incomeSums[$index] - $outcomeSums[$index]), $adjustment['ai'], 8),
            ];
        }

        return $series;
    }

    /**
     * @param  array<string, array{trial: numeric-string, ai: numeric-string, credits: numeric-string}>  $adjustments
     * @return array{trial: numeric-string, ai: numeric-string, credits: numeric-string}
     */
    private function sumAdjustments(array $adjustments, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $result = ['trial' => '0.00000000', 'ai' => '0.00000000', 'credits' => '0.000000'];

        foreach ($adjustments as $date => $amount) {
            if ($date < $from->toDateString() || $date > $to->toDateString()) {
                continue;
            }

            $result['trial'] = bcadd($result['trial'], $amount['trial'], 8);
            $result['ai'] = bcadd($result['ai'], $amount['ai'], 8);
            $result['credits'] = bcadd($result['credits'], $amount['credits'], 6);
        }

        return $result;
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

        $mrr = $this->lookup->mrrCents($active);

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
