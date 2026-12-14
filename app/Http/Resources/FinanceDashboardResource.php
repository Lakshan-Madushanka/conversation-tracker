<?php

declare(strict_types=1);

namespace App\Http\Resources;

use Carbon\CarbonImmutable;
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
 *     trial_ai_cost_cents: int
 * }
 */
final class FinanceDashboardResource extends JsonResource
{
    /**
     * @param  Totals  $totals
     * @param  list<array{label: string, income_cents: int, outcome_cents: int, net_cents: int}>  $series
     * @param  array{mrr_cents: int, active_subscribers: int, on_trial: int, trials_started: int, trials_converted: int, conversion_rate: float}  $subscriptions
     */
    public function __construct(
        private readonly array $totals,
        private readonly array $series,
        private readonly array $subscriptions,
        private readonly string $period,
        private readonly CarbonImmutable $from,
        private readonly CarbonImmutable $to,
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
            'period' => $this->period,
            'range' => [
                'from' => $this->from->toDateString(),
                'to' => $this->to->toDateString(),
            ],
            'totals' => $this->totals,
            'series' => $this->series,
            'subscriptions' => array_merge($this->subscriptions, [
                'conversion_rate' => round($this->subscriptions['conversion_rate'], 4),
            ]),
        ];
    }
}
