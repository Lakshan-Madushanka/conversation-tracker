<?php

declare(strict_types=1);

use App\Enums\Plan;
use Tests\TestCase;

uses(TestCase::class);

it('reads the plan catalogue from configuration', function (): void {
    expect(Plan::cases())->toBe([Plan::Starter, Plan::Plus, Plan::Pro])
        ->and(Plan::Starter->label())->toBe('Starter')
        ->and(Plan::Plus->label())->toBe('Plus')
        ->and(Plan::Pro->label())->toBe('Pro')
        ->and(Plan::Starter->priceCents())->toBe(500)
        ->and(Plan::Plus->priceCents())->toBe(1200)
        ->and(Plan::Pro->priceCents())->toBe(2500)
        ->and(Plan::Starter->credits())->toBe(500)
        ->and(Plan::Plus->credits())->toBe(1500)
        ->and(Plan::Pro->credits())->toBe(4000)
        ->and(Plan::Starter->creditValue())->toBe('0.01')
        ->and(Plan::Plus->creditValue())->toBe('0.008')
        ->and(Plan::Pro->creditValue())->toBe('0.00625');
});

it('finds a plan from a configured Stripe price id', function (): void {
    config([
        'billing.plans.starter.stripe_price_id' => 'price_starter',
        'billing.plans.plus.stripe_price_id' => 'price_plus',
        'billing.plans.pro.stripe_price_id' => 'price_pro',
    ]);

    expect(Plan::Starter->stripePriceId())->toBe('price_starter')
        ->and(Plan::Plus->stripePriceId())->toBe('price_plus')
        ->and(Plan::Starter->isConfigured())->toBeTrue()
        ->and(Plan::fromStripePriceId('price_plus'))->toBe(Plan::Plus)
        ->and(Plan::fromStripePriceId('price_pro'))->toBe(Plan::Pro)
        ->and(Plan::fromStripePriceId('price_missing'))->toBeNull()
        ->and(Plan::fromStripePriceId(null))->toBeNull()
        ->and(Plan::fromStripePriceId(''))->toBeNull();
});

it('treats a blank or missing Stripe price id as not configured', function (): void {
    config([
        'billing.plans.starter.stripe_price_id' => '',
        'billing.plans.plus.stripe_price_id' => null,
    ]);

    expect(Plan::Starter->stripePriceId())->toBeNull()
        ->and(Plan::Starter->isConfigured())->toBeFalse()
        ->and(Plan::Plus->stripePriceId())->toBeNull()
        ->and(Plan::Plus->isConfigured())->toBeFalse();
});

it('asks more money per month for an upgrade', function (): void {
    expect(Plan::Plus->isUpgradeFrom(Plan::Starter))->toBeTrue()
        ->and(Plan::Pro->isUpgradeFrom(Plan::Starter))->toBeTrue()
        ->and(Plan::Pro->isUpgradeFrom(Plan::Plus))->toBeTrue()
        ->and(Plan::Starter->isUpgradeFrom(Plan::Plus))->toBeFalse()
        ->and(Plan::Plus->isUpgradeFrom(Plan::Plus))->toBeFalse();
});

it('lists its stored values for validation and payloads', function (): void {
    expect(Plan::values())->toBe(['starter', 'plus', 'pro']);
});
