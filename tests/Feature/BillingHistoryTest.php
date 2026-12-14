<?php

declare(strict_types=1);

use App\Enums\AiFeature;
use App\Enums\CreditGrantType;
use App\Enums\FinancialDirection;
use App\Enums\FinancialTransactionType;
use App\Models\CreditGrant;
use App\Models\FinancialTransaction;
use App\Models\Usage;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

/**
 * The learner's own billing and credit history.
 *
 * The page shows the account's credits and money only. Another learner's
 * grants, use and payments must never appear, even when both exist.
 */
it('sends a guest to sign in before showing billing', function (): void {
    asGuest();

    $this->get(route('settings.billing'))->assertRedirect(route('login'));
});

it('shows the learner their balance, grants, use and payments', function (): void {
    $learner = User::factory()->create();

    CreditGrant::factory()->for($learner)->create([
        'type' => CreditGrantType::Plan,
        'credits' => '100.000000',
        'credits_remaining' => '60.000000',
        'expires_at' => now()->addMonth(),
    ]);

    Usage::factory()->create([
        'user_id' => $learner->id,
        'feature' => AiFeature::RolePlayQuestion,
        'credits_used' => '40.000000',
    ]);

    FinancialTransaction::factory()->create([
        'user_id' => $learner->id,
        'type' => FinancialTransactionType::Topup,
        'direction' => FinancialDirection::Income,
        'amount_cents' => 500,
        'stripe_ref' => 'ch_learner',
        'occurred_at' => now(),
    ]);

    $this->actingAs($learner)
        ->get(route('settings.billing'))
        ->assertOk()
        ->assertInertia(fn (Assert $page): Assert => $page
            ->component('settings/Billing')
            ->where('balance', '60.00000000')
            ->where('subscription.subscribed', false)
            ->has('grants', 1)
            ->where('grants.0.type', 'plan')
            ->where('grants.0.type_label', 'Plan')
            ->where('grants.0.credits', '100.00000000')
            ->where('grants.0.remaining', '60.00000000')
            ->has('usage', 1)
            ->where('usage.0.feature', 'role_play_question')
            ->where('usage.0.label', 'Role-play question')
            ->where('usage.0.credits', '40.000000')
            ->where('usage.0.calls', 1)
            ->has('payments', 1)
            ->where('payments.0.type', 'topup')
            ->where('payments.0.type_label', 'Top-up')
            ->where('payments.0.amount_cents', 500)
            ->where('payments.0.reference', 'ch_learner')
            ->has('topup')
        );
});

it('never shows another learner their credits or payments', function (): void {
    $learner = User::factory()->create();
    $other = User::factory()->create();

    CreditGrant::factory()->for($other)->create([
        'credits' => '900.000000',
        'credits_remaining' => '900.000000',
    ]);

    FinancialTransaction::factory()->create([
        'user_id' => $other->id,
        'amount_cents' => 9999,
        'stripe_ref' => 'ch_other',
        'occurred_at' => now(),
    ]);

    $this->actingAs($learner)
        ->get(route('settings.billing'))
        ->assertOk()
        ->assertInertia(fn (Assert $page): Assert => $page
            ->where('balance', '0.000000')
            ->has('grants', 0)
            ->has('usage', 0)
            ->has('payments', 0)
        );
});
