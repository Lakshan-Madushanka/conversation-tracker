<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Notebook;
use App\Models\Topic;
use App\Support\CurrentLearner;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Notebook>
 */
class NotebookFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $name = fake()->unique()->words(2, true);

        return [
            'user_id' => CurrentLearner::requireId(...),
            'name' => ucfirst(is_array($name) ? implode(' ', $name) : $name),
            // The topic belongs to the same learner as the notebook, even when
            // a test names a different owner for the notebook.
            'topic_id' => fn (array $attributes): int => Topic::factory()
                ->create(['user_id' => $attributes['user_id']])
                ->id,
            'description_html' => null,
            'description_text' => null,
            'client_key' => null,
        ];
    }
}
