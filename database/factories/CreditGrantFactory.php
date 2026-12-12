<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\CreditGrantType;
use App\Models\CreditGrant;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CreditGrant>
 */
class CreditGrantFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'type' => CreditGrantType::Plan,
            'credits' => '500',
            'credits_remaining' => '500',
            'credit_value' => '0.01',
            'stripe_ref' => null,
            'expires_at' => now()->addMonth(),
        ];
    }

    /** A card-free trial grant, expiring with the trial. */
    public function trial(): static
    {
        return $this->state(fn (): array => [
            'type' => CreditGrantType::Trial,
            'credits' => '250',
            'credits_remaining' => '250',
            'credit_value' => '0.01',
            'expires_at' => now()->addDays(7),
        ]);
    }

    /** A bought top-up, drawn last and expiring at the period's end. */
    public function topup(): static
    {
        return $this->state(fn (): array => [
            'type' => CreditGrantType::Topup,
            'credits' => '75',
            'credits_remaining' => '75',
        ]);
    }

    /**
     * A grant part-spent down to the given remaining credits.
     *
     * @param  int|float|string  $remaining
     */
    public function remaining($remaining): static
    {
        return $this->state(fn (array $attributes): array => [
            'credits_remaining' => (string) $remaining,
            'credits' => (string) max((float) $attributes['credits'], (float) $remaining),
        ]);
    }

    /** A grant whose period has already ended. */
    public function expired(): static
    {
        return $this->state(fn (): array => [
            'expires_at' => now()->subDay(),
        ]);
    }
}
