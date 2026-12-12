<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\AiModel;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AiModel>
 */
class AiModelFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'provider' => 'openai',
            'model' => 'gpt-5-mini',
            'display_name' => 'GPT-5 mini',
            'input_rate' => '0.25000000',
            'output_rate' => '2.00000000',
            'cached_input_rate' => null,
            'is_active' => true,
            'effective_from' => now()->subDay(),
        ];
    }

    /** A Gemini row, the other provider AI Mode is specced against. */
    public function gemini(): static
    {
        return $this->state(fn (): array => [
            'provider' => 'gemini',
            'model' => 'gemini-2.5-flash',
            'display_name' => 'Gemini 2.5 Flash',
            'input_rate' => '0.30000000',
            'output_rate' => '2.50000000',
        ]);
    }

    /** A deactivated row: kept for history, never selectable or chargeable. */
    public function retired(): static
    {
        return $this->state(fn (): array => [
            'is_active' => false,
        ]);
    }
}
