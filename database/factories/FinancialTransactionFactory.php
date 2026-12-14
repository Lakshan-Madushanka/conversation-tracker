<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\FinancialDirection;
use App\Enums\FinancialTransactionType;
use App\Models\FinancialTransaction;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<FinancialTransaction>
 */
class FinancialTransactionFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'type' => FinancialTransactionType::Topup,
            'direction' => FinancialDirection::Income,
            'amount_cents' => (int) config('billing.topup.price_cents'),
            'currency' => (string) config('billing.currency'),
            'plan' => null,
            'stripe_ref' => 'ch_'.fake()->unique()->bothify('??########'),
            'occurred_at' => now(),
            'meta' => null,
        ];
    }

    public function subscriptionPayment(string $periodStart, string $periodEnd): static
    {
        return $this->state(fn (): array => [
            'type' => FinancialTransactionType::SubscriptionPayment,
            'direction' => FinancialDirection::Income,
            'amount_cents' => 1200,
            'stripe_ref' => 'in_'.fake()->unique()->bothify('??########'),
            'meta' => [
                'period_start' => $periodStart,
                'period_end' => $periodEnd,
            ],
        ]);
    }

    public function refund(): static
    {
        return $this->state(fn (): array => [
            'type' => FinancialTransactionType::Refund,
            'direction' => FinancialDirection::Outcome,
            'stripe_ref' => 're_'.fake()->unique()->bothify('??########'),
        ]);
    }

    public function stripeFee(): static
    {
        return $this->state(fn (): array => [
            'type' => FinancialTransactionType::StripeFee,
            'direction' => FinancialDirection::Outcome,
            'user_id' => null,
            'stripe_ref' => 'txn_'.fake()->unique()->bothify('??########'),
        ]);
    }
}
