<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\AiFeature;
use App\Models\Usage;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Usage>
 */
class UsageFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'subscription_id' => null,
            'ai_model_id' => null,
            'provider' => 'openai',
            'model' => 'gpt-5-mini',
            'feature' => AiFeature::RolePlayQuestion,
            'input_tokens' => fake()->numberBetween(200, 800),
            'output_tokens' => fake()->numberBetween(100, 400),
            'ai_charge' => '0.00100000',
            'platform_charge' => '0.00060000',
            'total_charge' => '0.00160000',
            'credits_used' => '0.16000000',
            'period_start' => now()->subDays(3),
            'period_end' => now()->addDays(27),
        ];
    }
}
