<?php

declare(strict_types=1);

use App\Models\SubscriptionPlan;
use App\Models\SubscriptionPlanPrice;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

it('backfills a ledger row for every existing plan price id', function (): void {
    Schema::drop('subscription_plan_prices');

    SubscriptionPlan::query()->update(['stripe_price_id' => null]);

    $planId = DB::table('subscription_plans')->insertGetId([
        'slug' => 'legacy',
        'name' => 'Legacy',
        'label' => null,
        'price_cents' => 700,
        'credits' => 700,
        'credit_value' => '0.01',
        'description' => null,
        'stripe_price_id' => 'price_legacy',
        'is_active' => false,
        'sort_order' => 0,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $migration = require database_path('migrations/2026_12_16_134922_create_subscription_plan_prices_table.php');
    $migration->up();

    $row = SubscriptionPlanPrice::query()->sole();

    expect($row->subscription_plan_id)->toBe($planId)
        ->and($row->stripe_price_id)->toBe('price_legacy')
        ->and($row->amount_cents)->toBe(700)
        ->and($row->currency)->toBe('usd')
        ->and($row->interval)->toBe('month')
        ->and($row->archived_at)->toBeNull();
});

it('resolves both current and superseded prices to the plan', function (): void {
    $plan = SubscriptionPlan::factory()->create(['stripe_price_id' => 'price_current']);

    SubscriptionPlanPrice::query()->create([
        'subscription_plan_id' => $plan->id,
        'stripe_price_id' => 'price_old',
        'amount_cents' => 500,
        'currency' => 'usd',
        'interval' => 'month',
        'archived_at' => now(),
    ]);

    SubscriptionPlanPrice::query()->create([
        'subscription_plan_id' => $plan->id,
        'stripe_price_id' => 'price_pending',
        'amount_cents' => 600,
        'currency' => 'usd',
        'interval' => 'month',
    ]);

    expect(SubscriptionPlan::forStripePriceId('price_current')?->is($plan))->toBeTrue()
        ->and(SubscriptionPlan::forStripePriceId('price_old')?->is($plan))->toBeTrue()
        ->and(SubscriptionPlan::forStripePriceId('price_missing'))->toBeNull()
        ->and($plan->prices()->count())->toBe(3)
        ->and($plan->stripePriceIds())->toEqualCanonicalizing(['price_current', 'price_old', 'price_pending'])
        ->and($plan->pendingPriceIds())->toBe(['price_pending']);
});
