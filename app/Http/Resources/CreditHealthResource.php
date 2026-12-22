<?php

declare(strict_types=1);

namespace App\Http\Resources;

use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * The credit health payload: the movement totals for the chosen range, the
 * live outstanding balance, and the top-up revenue that came with it.
 */
final class CreditHealthResource extends JsonResource
{
    /**
     * @param  array{
     *     granted: numeric-string,
     *     used: numeric-string,
     *     expired: numeric-string,
     *     outstanding: numeric-string,
     *     topup_revenue_cents: int,
     *     topups_sold: int,
     *     breakage_rate: float
     * }  $summary
     */
    public function __construct(
        private array $summary,
        private readonly int $trialCost,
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
            'range' => [
                'from' => $this->from->toDateString(),
                'to' => $this->to->toDateString(),
            ],
            'summary' => array_merge($this->summary, [
                'breakage_rate' => round($this->summary['breakage_rate'], 4),
            ]),
            'trial_ai_cost_cents' => $this->trialCost,
        ];
    }
}
