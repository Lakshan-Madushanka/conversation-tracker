<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\AuditActorType;
use App\Models\AuditLog;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AuditLog>
 */
class AuditLogFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'actor_type' => AuditActorType::Admin,
            'actor_id' => null,
            'action' => 'test.event',
            'subject_type' => null,
            'subject_id' => null,
            'old_values' => null,
            'new_values' => null,
            'ip_address' => '127.0.0.1',
            'user_agent' => 'Pest',
        ];
    }

    public function system(): static
    {
        return $this->state(fn (): array => [
            'actor_type' => AuditActorType::System,
            'ip_address' => null,
            'user_agent' => null,
        ]);
    }
}
