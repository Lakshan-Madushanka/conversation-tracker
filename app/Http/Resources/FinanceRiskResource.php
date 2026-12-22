<?php

declare(strict_types=1);

namespace App\Http\Resources;

use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * The risk screen payload: accounts losing money on AI use and accounts whose
 * use jumped away from their own ordinary day.
 */
final class FinanceRiskResource extends JsonResource
{
    /**
     * @param  list<array{user_id: int, name: string, email: string, revenue_cents: int, ai_cost_cents: int, margin_cents: int}>  $negativeMargin
     * @param  list<array{user_id: int, name: string, email: string, credits_recent: numeric-string, daily_average: numeric-string, multiple: float}>  $usageSpikes
     */
    public function __construct(
        private readonly array $negativeMargin,
        private readonly array $usageSpikes,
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
            'negative_margin' => $this->negativeMargin,
            'usage_spikes' => $this->usageSpikes,
            'trial_ai_cost_cents' => $this->trialCost,
        ];
    }
}
