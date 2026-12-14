<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\DailyFinancial;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<DailyFinancial>
 */
class DailyFinancialFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'date' => now()->toDateString(),
            'plan' => null,
            'feature' => null,
            'ai_model_id' => null,
            'income_cents' => 0,
            'ai_cost_cents' => 0,
            'platform_charge_cents' => 0,
            'stripe_fee_cents' => 0,
            'refund_cents' => 0,
            'trial_ai_cost_cents' => 0,
            'credits_granted' => '0.000000',
            'credits_used' => '0.000000',
            'credits_expired' => '0.000000',
        ];
    }
}
