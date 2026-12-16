<?php

declare(strict_types=1);

use App\Enums\AiFeature;
use App\Enums\FinancialDirection;
use App\Enums\FinancialTransactionType;
use App\Models\AiModel;
use App\Models\CreditGrant;
use App\Models\DailyFinancial;
use App\Models\FinancialTransaction;
use App\Models\Usage;
use App\Models\User;
use App\Support\Money;
use App\Support\RevenueAccrual;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;

it('refuses every update and delete of a financial transaction', function (): void {
    $row = FinancialTransaction::factory()->create();

    expect(fn () => $row->update(['amount_cents' => 1]))
        ->toThrow(LogicException::class, 'Financial transactions are append-only.');

    expect(fn () => $row->delete())
        ->toThrow(LogicException::class, 'Financial transactions are append-only.');

    expect(fn () => FinancialTransaction::query()->update(['amount_cents' => 1]))
        ->toThrow(LogicException::class, 'Financial transactions are append-only.');

    expect(fn () => FinancialTransaction::query()->delete())
        ->toThrow(LogicException::class, 'Financial transactions are append-only.');
});

it('treats a replayed stripe reference as a duplicate row', function (): void {
    $row = FinancialTransaction::factory()->create(['stripe_ref' => 'in_1']);

    expect(fn () => FinancialTransaction::factory()->create([
        'type' => $row->type,
        'stripe_ref' => 'in_1',
    ]))->toThrow(UniqueConstraintViolationException::class);
});

it('accrues a subscription payment across its period and rounds onto the last day', function (): void {
    $transaction = FinancialTransaction::factory()->create([
        'type' => FinancialTransactionType::SubscriptionPayment,
        'direction' => FinancialDirection::Income,
        'amount_cents' => 1000,
        'occurred_at' => '2026-06-01 09:00:00',
        'meta' => [
            'period_start' => '2026-06-01',
            'period_end' => '2026-06-04',
        ],
    ]);

    $accrual = new RevenueAccrual;

    expect($accrual->centsForDate($transaction, CarbonImmutable::parse('2026-06-01')))->toBe(333)
        ->and($accrual->centsForDate($transaction, CarbonImmutable::parse('2026-06-02')))->toBe(333)
        ->and($accrual->centsForDate($transaction, CarbonImmutable::parse('2026-06-03')))->toBe(334)
        ->and($accrual->centsForDate($transaction, CarbonImmutable::parse('2026-06-04')))->toBe(0);
});

it('recognises a top-up, refund and fee on the day they occurred', function (): void {
    $topup = FinancialTransaction::factory()->create([
        'amount_cents' => 100,
        'occurred_at' => '2026-06-15 10:00:00',
    ]);
    $refund = FinancialTransaction::factory()->refund()->create([
        'amount_cents' => 50,
        'occurred_at' => '2026-06-15 11:00:00',
    ]);

    $accrual = new RevenueAccrual;

    expect($accrual->centsForDate($topup, CarbonImmutable::parse('2026-06-15')))->toBe(100)
        ->and($accrual->centsForDate($refund, CarbonImmutable::parse('2026-06-15')))->toBe(50)
        ->and($accrual->centsForDate($topup, CarbonImmutable::parse('2026-06-16')))->toBe(0);
});

it('aggregates one date from income, usage, fees and credit movement', function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-06-15 12:00:00'));

    $user = User::factory()->create(['stripe_id' => 'cus_aggregate']);
    $subscription = $user->subscriptions()->create([
        'type' => 'default',
        'stripe_id' => 'sub_aggregate',
        'stripe_status' => 'active',
        'stripe_price' => 'price_plus',
    ]);
    $model = AiModel::factory()->gemini()->create();

    FinancialTransaction::factory()->create([
        'user_id' => $user->id,
        'type' => FinancialTransactionType::SubscriptionPayment,
        'direction' => FinancialDirection::Income,
        'amount_cents' => 3000,
        'plan' => 'plus',
        'occurred_at' => '2026-06-01 09:00:00',
        'meta' => ['period_start' => '2026-06-01', 'period_end' => '2026-07-01'],
    ]);

    FinancialTransaction::factory()->create([
        'user_id' => $user->id,
        'amount_cents' => 100,
    ]);

    FinancialTransaction::factory()->refund()->create([
        'user_id' => $user->id,
        'amount_cents' => 50,
    ]);

    FinancialTransaction::factory()->stripeFee()->create([
        'amount_cents' => 20,
    ]);

    Usage::factory()->create([
        'user_id' => $user->id,
        'subscription_id' => $subscription->id,
        'ai_model_id' => $model->id,
        'feature' => AiFeature::RolePlayQuestion,
        'ai_charge' => '0.50000000',
        'platform_charge' => '0.30000000',
        'total_charge' => '0.80000000',
        'credits_used' => '50.00000000',
    ]);

    Usage::factory()->create([
        'user_id' => $user->id,
        'subscription_id' => null,
        'ai_model_id' => $model->id,
        'feature' => AiFeature::TopicSuggestion,
        'ai_charge' => '0.20000000',
        'platform_charge' => '0.12000000',
        'total_charge' => '0.32000000',
        'credits_used' => '20.00000000',
    ]);

    CreditGrant::factory()->create([
        'user_id' => $user->id,
        'credits' => '500',
        'credits_remaining' => '400',
        'expires_at' => '2026-07-15 00:00:00',
    ]);

    CreditGrant::factory()->create([
        'user_id' => $user->id,
        'credits' => '75',
        'credits_remaining' => '25',
        'expires_at' => '2026-06-15 23:59:59',
    ]);

    $this->artisan('finance:aggregate', ['--date' => '2026-06-15'])->assertSuccessful();

    $rows = DailyFinancial::query()->whereDate('date', '2026-06-15')->get();

    expect($rows->sum('income_cents'))->toBe(200)
        ->and($rows->sum('ai_cost_cents'))->toBe(70)
        ->and($rows->sum('platform_charge_cents'))->toBe(42)
        ->and($rows->sum('stripe_fee_cents'))->toBe(20)
        ->and($rows->sum('refund_cents'))->toBe(50)
        ->and($rows->sum('trial_ai_cost_cents'))->toBe(20)
        ->and((float) $rows->sum('credits_granted'))->toBe(575.0)
        ->and((float) $rows->sum('credits_used'))->toBe(70.0)
        ->and((float) $rows->sum('credits_expired'))->toBe(25.0);
});

it('rebuilds a date instead of duplicating its rows', function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-06-15 12:00:00'));

    FinancialTransaction::factory()->create([
        'user_id' => null,
        'amount_cents' => 100,
    ]);

    $this->artisan('finance:aggregate', ['--date' => '2026-06-15'])->assertSuccessful();
    $this->artisan('finance:aggregate', ['--date' => '2026-06-15'])->assertSuccessful();

    expect(DailyFinancial::query()->whereDate('date', '2026-06-15')->count())->toBe(1)
        ->and(DailyFinancial::query()->sum('income_cents'))->toBe(100);
});

it('carries a late refund into the next aggregation without rewriting the transaction history', function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-06-15 12:00:00'));

    $payment = FinancialTransaction::factory()->create([
        'type' => FinancialTransactionType::Topup,
        'direction' => FinancialDirection::Income,
        'amount_cents' => 100,
        'occurred_at' => '2026-06-10 09:00:00',
    ]);

    $this->artisan('finance:aggregate', ['--date' => '2026-06-10'])->assertSuccessful();

    expect(DailyFinancial::query()->whereDate('date', '2026-06-10')->sum('income_cents'))->toBe(100)
        ->and(DailyFinancial::query()->whereDate('date', '2026-06-10')->sum('refund_cents'))->toBe(0);

    // Stripe opens the refund days after the night already aggregated the
    // payment's day. The refund belongs on the day it occurred, and the old
    // day's aggregate keeps the figures it was built from.
    FinancialTransaction::factory()->refund()->create([
        'amount_cents' => 60,
        'occurred_at' => '2026-06-12 15:00:00',
    ]);

    $this->artisan('finance:aggregate', ['--date' => '2026-06-12'])->assertSuccessful();

    expect(DailyFinancial::query()->whereDate('date', '2026-06-12')->sum('refund_cents'))->toBe(60)
        ->and(DailyFinancial::query()->whereDate('date', '2026-06-10')->sum('income_cents'))->toBe(100)
        ->and(DailyFinancial::query()->whereDate('date', '2026-06-10')->sum('refund_cents'))->toBe(0)
        ->and(FinancialTransaction::query()->count())->toBe(2)
        ->and($payment->refresh()->amount_cents)->toBe(100);
});

it('converts dollar strings to integer cents without a float', function (): void {
    expect(Money::toCents('0.50000000'))->toBe(50)
        ->and(Money::toCents('0.00100000'))->toBe(0)
        ->and(Money::toCents('0.00500000'))->toBe(1)
        ->and(Money::toDollars(1250))->toBe('12.50000000');
});
