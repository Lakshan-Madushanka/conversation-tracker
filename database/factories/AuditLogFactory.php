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
            'log_name' => 'admin',
            'description' => 'Test event',
            'event' => 'test.event',
            'subject_type' => null,
            'subject_id' => null,
            'causer_type' => null,
            'causer_id' => null,
            'actor_type' => AuditActorType::Admin,
            'attribute_changes' => null,
            'properties' => ['ip' => '127.0.0.1', 'user_agent' => 'Pest'],
        ];
    }

    public function system(): static
    {
        return $this->state(fn (): array => [
            'actor_type' => AuditActorType::System,
            'properties' => null,
        ]);
    }
}
