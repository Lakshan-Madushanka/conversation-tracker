<?php

declare(strict_types=1);

use App\Support\CreditCostCalculator;
use Tests\TestCase;

uses(TestCase::class);

it('charges tokens at their per-million rates plus the configured platform share', function (): void {
    // 250,000 input at $0.25/M = $0.0625; 100,000 output at $2.00/M = $0.20.
    // ai = $0.2625, platform (60%) = $0.1575, total = $0.42.
    $cost = CreditCostCalculator::calculate(
        inputTokens: 250_000,
        outputTokens: 100_000,
        inputRatePerMillion: '0.25',
        outputRatePerMillion: '2.00',
        creditValue: '0.01',
    );

    expect($cost['ai_charge'])->toBe('0.26250000')
        ->and($cost['platform_charge'])->toBe('0.15750000')
        ->and($cost['total_charge'])->toBe('0.42000000')
        ->and($cost['credits_used'])->toBe('42.000000');
});

it('converts to credits by the plan credit value at each plan price', function (): void {
    // total $0.42 at Plus ($0.008) and Pro ($0.00625) credit values.
    $plus = CreditCostCalculator::calculate(
        inputTokens: 250_000,
        outputTokens: 100_000,
        inputRatePerMillion: '0.25',
        outputRatePerMillion: '2.00',
        creditValue: '0.008',
    );

    $pro = CreditCostCalculator::calculate(
        inputTokens: 250_000,
        outputTokens: 100_000,
        inputRatePerMillion: '0.25',
        outputRatePerMillion: '2.00',
        creditValue: '0.00625',
    );

    expect($plus['credits_used'])->toBe('52.500000')
        ->and($pro['credits_used'])->toBe('67.200000');
});

it('rounds credits up so a call is never undercharged', function (): void {
    // $1.00 total at a $0.3 credit value is 3.333333… credits.
    $cost = CreditCostCalculator::calculate(
        inputTokens: 1_000_000,
        outputTokens: 0,
        inputRatePerMillion: '1.00',
        outputRatePerMillion: '0.00',
        creditValue: '0.3',
        platformChargeRate: '0.00',
    );

    expect($cost['total_charge'])->toBe('1.00000000')
        ->and($cost['credits_used'])->toBe('3.333334');
});

it('honours a configured platform charge rate override', function (): void {
    $cost = CreditCostCalculator::calculate(
        inputTokens: 1_000_000,
        outputTokens: 0,
        inputRatePerMillion: '1.00',
        outputRatePerMillion: '0.00',
        creditValue: '0.01',
        platformChargeRate: '0.50',
    );

    expect($cost['ai_charge'])->toBe('1.00000000')
        ->and($cost['platform_charge'])->toBe('0.50000000')
        ->and($cost['total_charge'])->toBe('1.50000000')
        ->and($cost['credits_used'])->toBe('150.000000');
});

it('reads the default platform charge from the billing configuration', function (): void {
    config(['billing.platform_charge_rate' => '0.25']);

    $cost = CreditCostCalculator::calculate(
        inputTokens: 1_000_000,
        outputTokens: 0,
        inputRatePerMillion: '1.00',
        outputRatePerMillion: '0.00',
        creditValue: '0.01',
    );

    expect($cost['platform_charge'])->toBe('0.25000000')
        ->and($cost['total_charge'])->toBe('1.25000000');
});

it('charges nothing for an empty usage report', function (): void {
    $cost = CreditCostCalculator::calculate(
        inputTokens: 0,
        outputTokens: 0,
        inputRatePerMillion: '0.25',
        outputRatePerMillion: '2.00',
        creditValue: '0.01',
    );

    expect($cost['total_charge'])->toBe('0.00000000')
        ->and($cost['credits_used'])->toBe('0.000000');
});

it('refuses a credit with no positive value', function (): void {
    expect(fn (): array => CreditCostCalculator::calculate(
        inputTokens: 10,
        outputTokens: 10,
        inputRatePerMillion: '1.00',
        outputRatePerMillion: '1.00',
        creditValue: '0',
    ))->toThrow(InvalidArgumentException::class);
});

it('refuses negative token counts', function (): void {
    expect(fn (): array => CreditCostCalculator::calculate(
        inputTokens: -1,
        outputTokens: 10,
        inputRatePerMillion: '1.00',
        outputRatePerMillion: '1.00',
        creditValue: '0.01',
    ))->toThrow(InvalidArgumentException::class);
});
