<?php

declare(strict_types=1);

use App\Models\SubscriptionPlan;

it('formats the monthly price from cents', function (): void {
    expect((new SubscriptionPlan(['price_cents' => 500]))->formattedPrice())->toBe('$5.00')
        ->and((new SubscriptionPlan(['price_cents' => 12345]))->formattedPrice())->toBe('$123.45')
        ->and((new SubscriptionPlan(['price_cents' => 7]))->formattedPrice())->toBe('$0.07');
});

it('treats an empty stripe price id as unconfigured', function (): void {
    expect((new SubscriptionPlan(['stripe_price_id' => null]))->stripePriceId())->toBeNull()
        ->and((new SubscriptionPlan(['stripe_price_id' => '']))->isConfigured())->toBeFalse()
        ->and((new SubscriptionPlan(['stripe_price_id' => 'price_x']))->isConfigured())->toBeTrue();
});

it('calls a move to a pricier plan an upgrade', function (): void {
    $starter = new SubscriptionPlan(['price_cents' => 500]);
    $pro = new SubscriptionPlan(['price_cents' => 2500]);

    expect($pro->isUpgradeFrom($starter))->toBeTrue()
        ->and($starter->isUpgradeFrom($pro))->toBeFalse()
        ->and($starter->isUpgradeFrom(new SubscriptionPlan(['price_cents' => 500])))->toBeFalse();
});
