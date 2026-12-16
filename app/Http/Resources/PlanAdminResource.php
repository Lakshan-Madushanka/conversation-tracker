<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Enums\PlanSyncState;
use App\Models\PlanFeature;
use App\Models\SubscriptionPlan;
use App\Queries\PlanCatalogue;
use App\Queries\PlanPriceMoves;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * One plan card on the admin Plans screen.
 *
 * Besides the editable fields it carries what the switch, the edit form and
 * the sync badge need to explain themselves: whether anyone still subscribes,
 * whether the seven-day renewal window locks the plan, and how far its Stripe
 * price sync has got.
 */
final class PlanAdminResource extends JsonResource
{
    public function __construct(
        SubscriptionPlan $plan,
        private readonly PlanCatalogue $catalogue,
        private readonly PlanPriceMoves $moves,
    ) {
        parent::__construct($plan);
    }

    /**
     * @return array{
     *     id: int,
     *     slug: string,
     *     name: string,
     *     label: string|null,
     *     price: string,
     *     price_cents: int,
     *     credits: int,
     *     credit_value: string,
     *     description: string|null,
     *     configured: bool,
     *     sync_state: string,
     *     pending_price_moves: int,
     *     is_active: bool,
     *     subscribers: int,
     *     editable: bool,
     *     features: list<string>
     * }
     */
    public function toArray(Request $request): array
    {
        /** @var SubscriptionPlan $plan */
        $plan = $this->resource;
        $syncState = $this->syncState($plan);

        return [
            'id' => (int) $plan->getKey(),
            'slug' => $plan->slug,
            'name' => $plan->name,
            'label' => $plan->label,
            'price' => $plan->formattedPrice(),
            'price_cents' => $plan->price_cents,
            'credits' => $plan->credits,
            'credit_value' => $plan->credit_value,
            'description' => $plan->description,
            'configured' => $plan->isConfigured(),
            'sync_state' => $syncState->value,
            'pending_price_moves' => $syncState === PlanSyncState::Unconfigured
                ? 0
                : $this->moves->pendingCount($plan),
            'is_active' => $plan->is_active,
            'subscribers' => $this->catalogue->activeSubscriptionCount($plan),
            'editable' => $this->catalogue->isEditable($plan),
            'features' => array_values($plan->features
                ->map(fn (PlanFeature $feature): string => $feature->body)
                ->all()),
        ];
    }

    private function syncState(SubscriptionPlan $plan): PlanSyncState
    {
        if (! $plan->isConfigured()) {
            return PlanSyncState::Unconfigured;
        }

        if ($plan->stripe_sync_failed_at !== null) {
            return PlanSyncState::Failed;
        }

        return $plan->pendingPriceIds() === []
            ? PlanSyncState::Synced
            : PlanSyncState::Pending;
    }
}
