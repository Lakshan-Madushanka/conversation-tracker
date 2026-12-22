<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Support\FinanceRange;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * The finance dashboard payload: the chosen range, its totals, the trend and
 * the subscription measures.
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
final class FinanceDashboardResource extends JsonResource
{
    /**
     * @param  Totals  $totals
     * @param  list<array{key: string, label: string, income_cents: int, outcome_cents: int, net_cents: int, trial_ai_cost_cents: int, trial_ai_cost_dollars: numeric-string, outcome_dollars: numeric-string, net_dollars: numeric-string}>  $series
     * @param  array{mrr_cents: int, active_subscribers: int, on_trial: int, trials_started: int, trials_converted: int, conversion_rate: float, as_of: string, history_starts_at: string|null}  $subscriptions
     */
    public function __construct(
        private readonly array $totals,
        private readonly array $series,
        private readonly array $subscriptions,
        private readonly FinanceRange $range,
    ) {
        parent::__construct(null);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'currency' => (string) config('billing.currency'),
            'period' => $this->range->period->value,
            'period_label' => $this->range->period->label(),
            'trend_label' => $this->range->period->trendLabel(),
            'selection' => $this->range->selection,
            'range' => [
                'from' => $this->range->from->toDateString(),
                'to' => $this->range->to->toDateString(),
                'label' => $this->range->label(),
            ],
            'totals' => $this->totals,
            'series' => $this->series,
            'subscriptions' => array_merge($this->subscriptions, [
                'conversion_rate' => round($this->subscriptions['conversion_rate'], 4),
            ]),
        ];
    }
}
