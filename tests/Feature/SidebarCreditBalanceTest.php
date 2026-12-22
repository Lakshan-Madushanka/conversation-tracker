<?php

declare(strict_types=1);

use App\Models\CreditGrant;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

it('shares only the signed-in learner’s spendable credit balance', function (): void {
    $learner = User::factory()->premium()->create();
    $other = User::factory()->create();

    CreditGrant::factory()->for($learner)->create([
        'credits_remaining' => '42.125',
        'expires_at' => now()->addMonth(),
    ]);
    CreditGrant::factory()->for($learner)->create([
        'credits_remaining' => '100',
        'expires_at' => now()->subDay(),
    ]);
    CreditGrant::factory()->for($other)->create([
        'credits_remaining' => '900',
        'expires_at' => now()->addMonth(),
    ]);

    $this->actingAs($learner)
        ->get(route('billing.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page): Assert => $page
            ->where('credit_balance', '42.12500000'));
});

it('shares no credit balance with a free learner even when credits remain', function (): void {
    $learner = User::factory()->create();

    CreditGrant::factory()->for($learner)->create([
        'credits_remaining' => '42',
        'expires_at' => now()->addMonth(),
    ]);

    $this->actingAs($learner)
        ->get(route('billing.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page): Assert => $page
            ->where('credit_balance', null));
});

it('shares no credit balance with guests', function (): void {
    asGuest();

    $this->get(route('login'))
        ->assertOk()
        ->assertInertia(fn (Assert $page): Assert => $page
            ->where('credit_balance', null));
});
