<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\PracticeSession;
use App\Models\Topic;
use App\Support\CurrentLearner;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PracticeSession>
 */
class PracticeSessionFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => CurrentLearner::requireId(...),
            // The topic belongs to the same learner as the session, even when a
            // test names a different owner for the session.
            'topic_id' => fn (array $attributes): int => Topic::factory()
                ->create(['user_id' => $attributes['user_id']])
                ->id,
        ];
    }

    public function configure(): static
    {
        return $this->afterMaking(function (PracticeSession $session): void {
            $session->session_date ??= $session->created_at ?? now();
        });
    }

    /** A session the learner has finished. */
    public function finished(): static
    {
        return $this->state(fn (): array => [
            'status' => PracticeSession::STATUS_FINISHED,
            'finished_at' => now(),
        ]);
    }

    /** A finished session the learner has put away in the Archived view. */
    public function archived(): static
    {
        return $this->finished()->state(fn (): array => [
            'archived_at' => now(),
        ]);
    }
}
