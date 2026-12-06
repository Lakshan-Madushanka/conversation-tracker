<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Topic;
use App\Support\CurrentLearner;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Topic>
 */
class TopicFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $name = fake()->unique()->words(3, true);

        return [
            'user_id' => CurrentLearner::requireId(...),
            'name' => ucfirst(is_array($name) ? implode(' ', $name) : $name),
        ];
    }
}
