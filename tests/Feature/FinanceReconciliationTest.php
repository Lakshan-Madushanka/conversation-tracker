<?php

declare(strict_types=1);

use App\Enums\FinancialDirection;
use App\Enums\FinancialTransactionType;
use App\Models\FinancialTransaction;
use App\Models\User;
use App\Notifications\ReconciliationAlert;
use App\Support\StripeBalance;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Notification;
use Mockery\MockInterface;

beforeEach(function (): void {
    Notification::fake();
});

it('records Stripe fees and passes a day that agrees with Stripe', function (): void {
    $admin = User::factory()->admin()->create();
    $learner = User::factory()->create();

    FinancialTransaction::factory()->create([
        'user_id' => $learner->id,
        'type' => FinancialTransactionType::SubscriptionPayment,
        'direction' => FinancialDirection::Income,
        'amount_cents' => 1200,
        'occurred_at' => '2026-06-15 10:00:00',
    ]);

    $this->mock(StripeBalance::class, function (MockInterface $mock): void {
        $mock->shouldReceive('transactions')->once()->andReturn([
            [
                'id' => 'txn_charge',
                'type' => 'charge',
                'amount' => 1200,
                'fee' => -35,
                'source' => 'ch_charge',
                'created' => CarbonImmutable::parse('2026-06-15 10:00:00')->getTimestamp(),
            ],
        ]);
    });

    $this->artisan('finance:reconcile', ['--date' => '2026-06-15'])
        ->expectsOutputToContain('Reconciliation is clean')
        ->assertSuccessful();

    $fee = FinancialTransaction::query()
        ->where('type', FinancialTransactionType::StripeFee->value)
        ->sole();

    expect($fee->direction)->toBe(FinancialDirection::Outcome)
        ->and($fee->amount_cents)->toBe(35)
        ->and($fee->stripe_ref)->toBe('txn_charge');

    Notification::assertNotSentTo($admin, ReconciliationAlert::class);
});

it('flags a day whose income does not match Stripe', function (): void {
    $admin = User::factory()->admin()->create();

    FinancialTransaction::factory()->create([
        'type' => FinancialTransactionType::SubscriptionPayment,
        'direction' => FinancialDirection::Income,
        'amount_cents' => 500,
        'occurred_at' => '2026-06-15 10:00:00',
    ]);

    $this->mock(StripeBalance::class, function (MockInterface $mock): void {
        $mock->shouldReceive('transactions')->once()->andReturn([
            [
                'id' => 'txn_charge',
                'type' => 'charge',
                'amount' => 1200,
                'fee' => -35,
                'created' => CarbonImmutable::parse('2026-06-15 10:00:00')->getTimestamp(),
            ],
        ]);
    });

    $this->artisan('finance:reconcile', ['--date' => '2026-06-15'])
        ->expectsOutputToContain('Income: Stripe 1200 cents, ledger 500 cents.')
        ->assertFailed();

    Notification::assertSentTo($admin, ReconciliationAlert::class);
});

it('alerts the admins when Stripe cannot be reached', function (): void {
    $admin = User::factory()->admin()->create();

    $this->mock(StripeBalance::class, function (MockInterface $mock): void {
        $mock->shouldReceive('transactions')->once()->andThrow(new RuntimeException('Stripe is down'));
    });

    $this->artisan('finance:reconcile', ['--date' => '2026-06-15'])
        ->expectsOutputToContain('Reconciliation failed')
        ->assertFailed();

    Notification::assertSentTo(
        $admin,
        ReconciliationAlert::class,
        fn (ReconciliationAlert $alert): bool => $alert->failure !== null && str_contains($alert->failure, 'Stripe is down'),
    );
});
