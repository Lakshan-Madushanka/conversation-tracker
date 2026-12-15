<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\PlanFeature;
use App\Models\SubscriptionPlan;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PlanFeature>
 */
class PlanFeatureFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'subscription_plan_id' => SubscriptionPlan::factory(),
            'body' => fake()->sentence(6),
            'sort_order' => 0,
        ];
    }

    /** A common benefit, shown on every plan instead of on one card. */
    public function common(): static
    {
        return $this->state(fn (): array => ['subscription_plan_id' => null]);
    }
}
