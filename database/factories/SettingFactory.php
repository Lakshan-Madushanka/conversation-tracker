<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Setting;
use App\Support\CurrentLearner;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Setting>
 */
class SettingFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => CurrentLearner::requireId(...),
            'key' => fake()->unique()->slug(2),
            'value' => fake()->word(),
        ];
    }
}
