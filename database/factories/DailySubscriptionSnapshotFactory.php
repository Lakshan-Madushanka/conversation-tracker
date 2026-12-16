<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\DailySubscriptionSnapshot;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<DailySubscriptionSnapshot>
 */
class DailySubscriptionSnapshotFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'date' => now()->toDateString(),
            'mrr_cents' => 0,
            'active_subscribers' => 0,
            'on_trial' => 0,
            'trials_started' => 0,
            'trials_converted' => 0,
        ];
    }
}
