<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\PlanFeature;
use App\Models\SubscriptionPlan;
use App\Queries\PlanCatalogue;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * One plan card on the admin Plans screen.
 *
 * Besides the editable fields it carries what the switch and the edit form
 * need to explain themselves: whether anyone still subscribes, and whether the
 * seven-day renewal window currently locks the plan.
 */
final class PlanAdminResource extends JsonResource
{
    public function __construct(SubscriptionPlan $plan, private readonly PlanCatalogue $catalogue)
    {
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
     *     stripe_price_id: string|null,
     *     configured: bool,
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
            'stripe_price_id' => $plan->stripePriceId(),
            'configured' => $plan->isConfigured(),
            'is_active' => $plan->is_active,
            'subscribers' => $this->catalogue->activeSubscriptionCount($plan),
            'editable' => $this->catalogue->isEditable($plan),
            'features' => array_values($plan->features
                ->map(fn (PlanFeature $feature): string => $feature->body)
                ->all()),
        ];
    }
}
