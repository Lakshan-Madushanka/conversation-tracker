<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\SubscriptionPlan;
use App\Models\SubscriptionPlanPrice;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<SubscriptionPlanPrice>
 */
class SubscriptionPlanPriceFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $name = fake()->unique()->word();

        return [
            'subscription_plan_id' => SubscriptionPlan::factory(),
            'stripe_price_id' => 'price_'.substr(hash('sha256', $name), 0, 12),
            'amount_cents' => 1000,
            'currency' => 'usd',
            'interval' => 'month',
            'archived_at' => null,
        ];
    }
}
