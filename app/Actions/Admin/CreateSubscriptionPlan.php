<?php

declare(strict_types=1);

namespace App\Actions\Admin;

use App\Actions\Audit\RecordAudit;
use App\Enums\AuditAction;
use App\Enums\AuditActorType;
use App\Models\PlanFeature;
use App\Models\SubscriptionPlan;
use App\Models\User;
use Illuminate\Support\Str;

/**
 * Creates a subscription plan with its ordered feature list.
 *
 * The slug is minted from the name and never changes afterwards: form
 * payloads, the pending_plan mirror and the finance reports name a plan by it.
 * A new plan starts deactivated so it only reaches learners once an admin
 * flips the switch, keeping activation's guards in one place.
 */
final readonly class CreateSubscriptionPlan
{
    public function __construct(private RecordAudit $recordAudit) {}

    /**
     * @param  array{name: string, label: string|null, price_cents: int, credits: int, credit_value: string, description: string|null, stripe_price_id: string|null}  $attributes
     * @param  list<string>  $features
     */
    public function handle(User $actor, array $attributes, array $features): SubscriptionPlan
    {
        $plan = SubscriptionPlan::query()->create([
            ...$attributes,
            'slug' => $this->uniqueSlug($attributes['name']),
            'is_active' => false,
            'sort_order' => (int) SubscriptionPlan::query()->max('sort_order') + 1,
        ]);

        $this->replaceFeatures($plan, $features);

        $this->recordAudit->handle(
            actorType: AuditActorType::Admin,
            action: AuditAction::AdminPlanCreated,
            actor: $actor,
            subject: $plan,
            newValues: $this->snapshot($plan, $features),
        );

        return $plan;
    }

    /**
     * @param  list<string>  $features
     */
    private function replaceFeatures(SubscriptionPlan $plan, array $features): void
    {
        foreach ($features as $index => $body) {
            PlanFeature::query()->create([
                'subscription_plan_id' => $plan->getKey(),
                'body' => $body,
                'sort_order' => $index,
            ]);
        }
    }

    /**
     * @param  list<string>  $features
     * @return array<string, mixed>
     */
    private function snapshot(SubscriptionPlan $plan, array $features): array
    {
        return [
            'slug' => $plan->slug,
            'name' => $plan->name,
            'label' => $plan->label,
            'price_cents' => $plan->price_cents,
            'credits' => $plan->credits,
            'credit_value' => $plan->credit_value,
            'stripe_price_id' => $plan->stripe_price_id,
            'features' => $features,
        ];
    }

    private function uniqueSlug(string $name): string
    {
        $base = Str::slug($name) ?: 'plan';
        $slug = $base;

        for ($suffix = 2; SubscriptionPlan::query()->where('slug', $slug)->exists(); $suffix++) {
            $slug = $base.'-'.$suffix;
        }

        return $slug;
    }
}
