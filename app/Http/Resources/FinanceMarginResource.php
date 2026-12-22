<?php

declare(strict_types=1);

namespace App\Http\Resources;

use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * The margin screen payload: one table per dimension, with the range it
 * covers so the page never has to guess what the figures mean.
 */
final class FinanceMarginResource extends JsonResource
{
    /**
     * @param  list<array<string, mixed>>  $byPlan
     * @param  list<array<string, mixed>>  $byFeature
     * @param  list<array<string, mixed>>  $byModel
     * @param  list<array<string, mixed>>  $byProvider
     */
    public function __construct(
        private readonly array $byPlan,
        private readonly array $byFeature,
        private readonly array $byModel,
        private readonly array $byProvider,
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
            'by_plan' => $this->byPlan,
            'by_feature' => $this->byFeature,
            'by_model' => $this->byModel,
            'by_provider' => $this->byProvider,
            'trial_ai_cost_cents' => $this->trialCost,
        ];
    }
}
