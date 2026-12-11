<?php

namespace Database\Factories;

use App\Enums\UserRole;
use App\Models\User;
use App\Support\TwoFactorAuthentication;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    /** A valid base32 secret, fixed so a test can mint codes from it. */
    public const string TWO_FACTOR_SECRET = 'JBSWY3DPEHPK3PXPJBSWY3DPEHPK3PXP';

    /**
     * The plaintext codes whose hashes withTwoFactor() stores.
     *
     * @var list<string>
     */
    public const array TWO_FACTOR_RECOVERY_CODES = [
        'AAAAA-AAAAA',
        'BBBBB-BBBBB',
        'CCCCC-CCCCC',
        'DDDDD-DDDDD',
        'EEEEE-EEEEE',
        'FFFFF-FFFFF',
        'GGGGG-GGGGG',
        'HHHHH-HHHHH',
    ];

    /**
     * The current password being used by the factory.
     */
    protected static ?string $password;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'email_verified_at' => now(),
            'password' => static::$password ??= Hash::make('password'),
            'remember_token' => Str::random(10),
        ];
    }

    /**
     * Indicate that the model's email address should be unverified.
     */
    public function unverified(): static
    {
        return $this->state(fn (array $attributes): array => [
            'email_verified_at' => null,
        ]);
    }

    /**
     * Indicate that the account signs in through a provider only.
     */
    public function socialOnly(): static
    {
        return $this->state(fn (array $attributes): array => [
            'password' => null,
        ]);
    }

    /**
     * Give the account two-factor authentication that is already enabled.
     *
     * The secret and recovery codes are fixed, so a test can mint a current
     * code or sign in with a known recovery code without reading the secret
     * back out of the model.
     */
    public function withTwoFactor(): static
    {
        return $this->state(function (array $attributes): array {
            $support = app(TwoFactorAuthentication::class);

            return [
                'two_factor_secret' => self::TWO_FACTOR_SECRET,
                'two_factor_confirmed_at' => now(),
                'two_factor_recovery_codes' => array_map(
                    $support->hashRecoveryCode(...),
                    self::TWO_FACTOR_RECOVERY_CODES,
                ),
                'two_factor_last_used_at' => null,
            ];
        });
    }

    /**
     * Give the account the admin role. Role is assigned out of band, so it is
     * forced here rather than being made mass-assignable.
     */
    public function admin(): static
    {
        return $this->afterMaking(function (User $user): void {
            $user->forceFill(['role' => UserRole::Admin]);
        });
    }

    /**
     * Lock the account out of sign-in. Suspension is never mass-assignable, so
     * it is forced here for tests that need an already-suspended account.
     */
    public function suspended(): static
    {
        return $this->afterMaking(function (User $user): void {
            $user->forceFill(['suspended_at' => now()]);
        });
    }

    /**
     * Put the account inside its deletion window. The timestamp is forced for
     * the same reason as suspension.
     */
    public function pendingDeletion(): static
    {
        return $this->afterMaking(function (User $user): void {
            $user->forceFill(['deletion_requested_at' => now()]);
        });
    }

    /**
     * Give the account an active Premium trial.
     *
     * The generic trial is the access Cashier reads; trial_used_at marks it as
     * consumed so the once-per-account rule holds. Review and Progress tests
     * use this because those screens are Premium-gated.
     */
    public function premium(): static
    {
        return $this->state(fn (array $attributes): array => [
            'trial_ends_at' => now()->addDays(7),
            'trial_used_at' => now(),
        ]);
    }
}
