<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\SubscriptionPlan;
use App\Models\SubscriptionPlanPrice;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<SubscriptionPlan>
 */
class SubscriptionPlanFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $name = fake()->unique()->word();

        return [
            'slug' => $name,
            'name' => ucfirst($name),
            'label' => 'Practice more',
            'price_cents' => 1000,
            'credits' => 1000,
            'credit_value' => '0.01',
            'description' => 'A plan for steady practice.',
            'stripe_price_id' => 'price_'.substr(hash('sha256', $name), 0, 12),
            'is_active' => true,
            'sort_order' => 0,
        ];
    }

    public function configure(): static
    {
        return $this->afterCreating(function (SubscriptionPlan $plan): void {
            $priceId = $plan->stripePriceId();

            if ($priceId === null) {
                return;
            }

            SubscriptionPlanPrice::query()->create([
                'subscription_plan_id' => $plan->id,
                'stripe_price_id' => $priceId,
                'amount_cents' => $plan->price_cents,
                'currency' => 'usd',
                'interval' => 'month',
            ]);
        });
    }

    /** A plan that is not in the learner's catalogue. */
    public function inactive(): static
    {
        return $this->state(fn (): array => ['is_active' => false]);
    }

    /** A plan whose Stripe price has not been wired up yet. */
    public function unconfigured(): static
    {
        return $this->state(fn (): array => ['stripe_price_id' => null]);
    }
}
