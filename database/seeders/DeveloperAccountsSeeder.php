<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Database\Seeder;

class DeveloperAccountsSeeder extends Seeder
{
    private const int ACCOUNTS_PER_ROLE = 5;

    public function run(): void
    {
        if (! app()->isLocal()) {
            return;
        }

        foreach (UserRole::cases() as $role) {
            for ($number = 1; $number <= self::ACCOUNTS_PER_ROLE; $number++) {
                $email = sprintf('developer-%s-%02d@example.test', $role->value, $number);

                if (User::query()->where('email', $email)->exists()) {
                    continue;
                }

                $attributes = [
                    'name' => sprintf('Developer %s %02d', $role->label(), $number),
                    'email' => $email,
                ];

                if ($role->isAdmin()) {
                    User::factory()->admin()->create($attributes);

                    continue;
                }

                User::factory()->create($attributes);
            }
        }
    }
}
