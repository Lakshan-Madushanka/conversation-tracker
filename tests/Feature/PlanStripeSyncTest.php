<?php

declare(strict_types=1);

use App\Jobs\MovePlanSubscribersToCurrentPrice;
use App\Models\AuditLog;
use App\Models\PlanFeature;
use App\Models\SubscriptionPlan;
use App\Models\SubscriptionPlanPrice;
use App\Models\User;
use App\Support\StripeCatalogue;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia as Assert;

/**
 * The admin plan payload for a new Team plan at $30.00 per month.
 *
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function planSyncPayload(array $overrides = []): array
{
    return array_merge([
        'name' => 'Team',
        'label' => 'For study groups',
        'price' => '30.00',
        'credits' => 6000,
        'credit_value' => '0.005',
        'description' => 'Room for a full week of practice.',
        'features' => ['6,000 credits each month', 'Group review sessions'],
    ], $overrides);
}

it('provisions a Stripe product, price and ledger row when creating a plan', function (): void {
    $productPlanId = null;
    $pricePlanProductId = null;

    $catalogue = Mockery::mock(StripeCatalogue::class);
    $catalogue->shouldReceive('createProduct')
        ->once()
        ->withArgs(function (SubscriptionPlan $plan) use (&$productPlanId): bool {
            $productPlanId = $plan->id;

            return $plan->slug === 'team'
                && $plan->name === 'Team'
                && $plan->description === 'Room for a full week of practice.';
        })
        ->andReturn('prod_team');
    $catalogue->shouldReceive('createPrice')
        ->once()
        ->withArgs(function (SubscriptionPlan $plan, int $amountCents) use (&$pricePlanProductId): bool {
            $pricePlanProductId = $plan->stripe_product_id;

            return $plan->stripe_product_id === 'prod_team' && $amountCents === 3000;
        })
        ->andReturn('price_team');
    $this->app->instance(StripeCatalogue::class, $catalogue);

    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)
        ->post(route('admin.plans.store'), planSyncPayload(['stripe_price_id' => 'price_pasted']))
        ->assertRedirect(route('admin.plans.index'))
        ->assertSessionHasNoErrors()
        ->assertSessionHas('success');

    $plan = SubscriptionPlan::query()->where('slug', 'team')->sole();
    $ledger = SubscriptionPlanPrice::query()->where('subscription_plan_id', $plan->id)->sole();
    $audit = AuditLog::query()->where('event', 'admin.plan.created')->sole();

    expect($productPlanId)->toBe($plan->id)
        ->and($pricePlanProductId)->toBe('prod_team')
        ->and($plan->stripe_product_id)->toBe('prod_team')
        ->and($plan->stripe_price_id)->toBe('price_team')
        ->and($plan->isConfigured())->toBeTrue()
        ->and($plan->is_active)->toBeFalse()
        ->and($ledger->stripe_price_id)->toBe('price_team')
        ->and($ledger->amount_cents)->toBe(3000)
        ->and($ledger->currency)->toBe('usd')
        ->and($ledger->interval)->toBe('month')
        ->and($ledger->archived_at)->toBeNull()
        ->and($audit->attribute_changes['attributes']['stripe_product_id'])->toBe('prod_team')
        ->and($audit->attribute_changes['attributes']['stripe_price_id'])->toBe('price_team');
});

it('rolls back plan creation and shows a stripe error when the product fails', function (): void {
    $catalogue = Mockery::mock(StripeCatalogue::class);
    $catalogue->shouldReceive('createProduct')->once()->andThrow(new RuntimeException('Stripe unavailable'));
    $catalogue->shouldReceive('createPrice')->never();
    $catalogue->shouldReceive('archiveProduct')->never();
    $this->app->instance(StripeCatalogue::class, $catalogue);

    $plansBefore = SubscriptionPlan::query()->count();
    $featuresBefore = PlanFeature::query()->count();
    $pricesBefore = SubscriptionPlanPrice::query()->count();
    $auditsBefore = AuditLog::query()->count();

    $this->actingAs(User::factory()->admin()->create())
        ->post(route('admin.plans.store'), planSyncPayload())
        ->assertSessionHasErrors(['stripe' => 'Stripe rejected the plan setup, so nothing was saved. Check the Stripe connection and try again.']);

    expect(SubscriptionPlan::query()->where('slug', 'team')->exists())->toBeFalse()
        ->and(SubscriptionPlan::query()->count())->toBe($plansBefore)
        ->and(PlanFeature::query()->count())->toBe($featuresBefore)
        ->and(SubscriptionPlanPrice::query()->count())->toBe($pricesBefore)
        ->and(AuditLog::query()->count())->toBe($auditsBefore);
});

it('rolls back plan creation, archives the product and shows a stripe error when the price fails', function (): void {
    $catalogue = Mockery::mock(StripeCatalogue::class);
    $catalogue->shouldReceive('createProduct')->once()->andReturn('prod_team');
    $catalogue->shouldReceive('createPrice')->once()->andThrow(new RuntimeException('Stripe unavailable'));
    $catalogue->shouldReceive('archiveProduct')->once()->with('prod_team');
    $this->app->instance(StripeCatalogue::class, $catalogue);

    $plansBefore = SubscriptionPlan::query()->count();
    $featuresBefore = PlanFeature::query()->count();
    $pricesBefore = SubscriptionPlanPrice::query()->count();
    $auditsBefore = AuditLog::query()->count();

    $this->actingAs(User::factory()->admin()->create())
        ->post(route('admin.plans.store'), planSyncPayload())
        ->assertSessionHasErrors(['stripe' => 'Stripe rejected the plan setup, so nothing was saved. Check the Stripe connection and try again.']);

    expect(SubscriptionPlan::query()->where('slug', 'team')->exists())->toBeFalse()
        ->and(SubscriptionPlan::query()->count())->toBe($plansBefore)
        ->and(PlanFeature::query()->count())->toBe($featuresBefore)
        ->and(SubscriptionPlanPrice::query()->count())->toBe($pricesBefore)
        ->and(AuditLog::query()->count())->toBe($auditsBefore);
});

/**
 * The edit payload for saving a plan, defaulting to its current values.
 *
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function planEditPayload(SubscriptionPlan $plan, array $overrides = []): array
{
    return array_merge([
        'name' => $plan->name,
        'label' => $plan->label,
        'price' => number_format($plan->price_cents / 100, 2, '.', ''),
        'credits' => $plan->credits,
        'credit_value' => $plan->credit_value,
        'description' => $plan->description,
        'features' => $plan->features()->pluck('body')->all(),
    ], $overrides);
}

/**
 * A Stripe price payload as the catalogue gateway returns it from findPrice.
 *
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function planSyncStripePrice(array $overrides = []): array
{
    return array_merge([
        'id' => 'price_starter',
        'object' => 'price',
        'active' => true,
        'currency' => 'usd',
        'unit_amount' => 500,
        'recurring' => ['interval' => 'month', 'interval_count' => 1],
        'product' => 'prod_legacy',
    ], $overrides);
}

/** A seeded plan that already carries its Stripe product ID. */
function planSyncConfiguredPlan(string $slug = 'starter'): SubscriptionPlan
{
    $plan = billingPlan($slug);
    $plan->forceFill(['stripe_product_id' => 'prod_'.$slug])->save();

    return $plan->refresh();
}

it('updates only the Stripe product when a plan is renamed', function (): void {
    Queue::fake();

    $plan = planSyncConfiguredPlan();
    $catalogue = Mockery::mock(StripeCatalogue::class);
    $catalogue->shouldReceive('updateProduct')
        ->once()
        ->withArgs(fn (SubscriptionPlan $given, string $productId): bool => $given->is($plan)
            && $given->name === 'Starter Lite'
            && $given->description === 'A calmer start.'
            && $productId === 'prod_starter');
    $catalogue->shouldNotReceive('findPrice');
    $catalogue->shouldNotReceive('createProduct');
    $catalogue->shouldNotReceive('createPrice');
    $catalogue->shouldNotReceive('archiveProduct');
    $catalogue->shouldNotReceive('archivePrice');
    $this->app->instance(StripeCatalogue::class, $catalogue);

    $this->actingAs(User::factory()->admin()->create())
        ->put(route('admin.plans.update', $plan), planEditPayload($plan, [
            'name' => 'Starter Lite',
            'description' => 'A calmer start.',
        ]))
        ->assertRedirect(route('admin.plans.index'))
        ->assertSessionHasNoErrors();

    $fresh = $plan->refresh();

    expect($fresh->name)->toBe('Starter Lite')
        ->and($fresh->description)->toBe('A calmer start.')
        ->and($fresh->stripe_product_id)->toBe('prod_starter')
        ->and($fresh->stripe_price_id)->toBe('price_starter')
        ->and(SubscriptionPlanPrice::query()->where('subscription_plan_id', $plan->id)->count())->toBe(1);

    Queue::assertNotPushed(MovePlanSubscribersToCurrentPrice::class);
});

it('creates a new price, links the ledger rows and queues the subscriber move on a price change', function (): void {
    Queue::fake();

    $plan = planSyncConfiguredPlan();
    $catalogue = Mockery::mock(StripeCatalogue::class);
    $catalogue->shouldReceive('findPrice')
        ->once()
        ->with('price_starter')
        ->andReturn(planSyncStripePrice(['product' => 'prod_starter']));
    $catalogue->shouldReceive('createPrice')
        ->once()
        ->withArgs(fn (SubscriptionPlan $given, int $amountCents, ?string $previous): bool => $given->is($plan)
            && $given->stripe_product_id === 'prod_starter'
            && $amountCents === 600
            && $previous === 'price_starter')
        ->andReturn('price_starter_v2');
    $catalogue->shouldNotReceive('updateProduct');
    $catalogue->shouldNotReceive('createProduct');
    $catalogue->shouldNotReceive('archiveProduct');
    $catalogue->shouldNotReceive('archivePrice');
    $this->app->instance(StripeCatalogue::class, $catalogue);

    $this->actingAs(User::factory()->admin()->create())
        ->put(route('admin.plans.update', $plan), planEditPayload($plan, ['price' => '6.00']))
        ->assertRedirect(route('admin.plans.index'))
        ->assertSessionHasNoErrors();

    $fresh = $plan->refresh();
    $oldRow = SubscriptionPlanPrice::query()->where('stripe_price_id', 'price_starter')->sole();
    $newRow = SubscriptionPlanPrice::query()->where('stripe_price_id', 'price_starter_v2')->sole();
    $audit = AuditLog::query()->where('event', 'admin.plan.updated')->sole();

    expect($fresh->price_cents)->toBe(600)
        ->and($fresh->stripe_price_id)->toBe('price_starter_v2')
        ->and($fresh->stripe_product_id)->toBe('prod_starter')
        ->and($oldRow->amount_cents)->toBe(500)
        ->and($oldRow->archived_at)->toBeNull()
        ->and($newRow->amount_cents)->toBe(600)
        ->and($newRow->archived_at)->toBeNull()
        ->and($audit->attribute_changes['old']['stripe_price_id'])->toBe('price_starter')
        ->and($audit->attribute_changes['attributes']['stripe_price_id'])->toBe('price_starter_v2');

    Queue::assertPushed(MovePlanSubscribersToCurrentPrice::class, fn (MovePlanSubscribersToCurrentPrice $job): bool => $job->planId === $plan->id);
});

it('keeps benefit-only edits local without calling Stripe or moving subscribers', function (): void {
    Queue::fake();

    $plan = planSyncConfiguredPlan();
    $catalogue = Mockery::mock(StripeCatalogue::class);
    $catalogue->shouldNotReceive('updateProduct');
    $catalogue->shouldNotReceive('findPrice');
    $catalogue->shouldNotReceive('createProduct');
    $catalogue->shouldNotReceive('createPrice');
    $catalogue->shouldNotReceive('archiveProduct');
    $catalogue->shouldNotReceive('archivePrice');
    $catalogue->shouldNotReceive('moveSubscriptionToPrice');
    $this->app->instance(StripeCatalogue::class, $catalogue);

    $this->actingAs(User::factory()->admin()->create())
        ->put(route('admin.plans.update', $plan), planEditPayload($plan, [
            'credits' => 700,
            'label' => 'More practice',
            'features' => ['700 credits every month'],
        ]))
        ->assertRedirect(route('admin.plans.index'))
        ->assertSessionHasNoErrors();

    $fresh = $plan->refresh();

    expect($fresh->credits)->toBe(700)
        ->and($fresh->label)->toBe('More practice')
        ->and($fresh->features()->pluck('body')->all())->toBe(['700 credits every month'])
        ->and($fresh->stripe_price_id)->toBe('price_starter');

    Queue::assertNotPushed(MovePlanSubscribersToCurrentPrice::class);
});

it('aborts the save without writing when the Stripe product update fails', function (): void {
    Queue::fake();

    $plan = planSyncConfiguredPlan();
    $featuresBefore = $plan->features()->pluck('body')->all();
    $catalogue = Mockery::mock(StripeCatalogue::class);
    $catalogue->shouldReceive('updateProduct')->once()->andThrow(new RuntimeException('Stripe unavailable'));
    $catalogue->shouldNotReceive('createPrice');
    $this->app->instance(StripeCatalogue::class, $catalogue);

    $this->actingAs(User::factory()->admin()->create())
        ->put(route('admin.plans.update', $plan), planEditPayload($plan, [
            'name' => 'Starter Lite',
            'price' => '6.00',
        ]))
        ->assertSessionHasErrors(['stripe' => 'Stripe rejected the plan change, so nothing was saved. Check the Stripe connection and try again.']);

    $fresh = $plan->refresh();

    expect($fresh->name)->toBe('Starter')
        ->and($fresh->price_cents)->toBe(500)
        ->and($fresh->stripe_product_id)->toBe('prod_starter')
        ->and($fresh->stripe_price_id)->toBe('price_starter')
        ->and($fresh->features()->pluck('body')->all())->toBe($featuresBefore)
        ->and(SubscriptionPlanPrice::query()->where('subscription_plan_id', $plan->id)->count())->toBe(1)
        ->and(AuditLog::query()->where('event', 'admin.plan.updated')->count())->toBe(0);

    Queue::assertNotPushed(MovePlanSubscribersToCurrentPrice::class);
});

it('aborts the save without writing when creating the Stripe price fails', function (): void {
    Queue::fake();

    $plan = planSyncConfiguredPlan();
    $catalogue = Mockery::mock(StripeCatalogue::class);
    $catalogue->shouldReceive('findPrice')->once()->with('price_starter')->andReturn(planSyncStripePrice(['product' => 'prod_starter']));
    $catalogue->shouldReceive('createPrice')->once()->andThrow(new RuntimeException('Stripe unavailable'));
    $this->app->instance(StripeCatalogue::class, $catalogue);

    $this->actingAs(User::factory()->admin()->create())
        ->put(route('admin.plans.update', $plan), planEditPayload($plan, ['price' => '6.00']))
        ->assertSessionHasErrors(['stripe' => 'Stripe rejected the plan change, so nothing was saved. Check the Stripe connection and try again.']);

    expect($plan->refresh()->price_cents)->toBe(500)
        ->and($plan->stripe_price_id)->toBe('price_starter')
        ->and(SubscriptionPlanPrice::query()->where('stripe_price_id', 'price_starter_v2')->exists())->toBeFalse()
        ->and(AuditLog::query()->where('event', 'admin.plan.updated')->count())->toBe(0);

    Queue::assertNotPushed(MovePlanSubscribersToCurrentPrice::class);
});

it('adopts a matching legacy Stripe price and its product without moving subscribers', function (): void {
    Queue::fake();

    $plan = billingPlan('starter');
    $catalogue = Mockery::mock(StripeCatalogue::class);
    $catalogue->shouldReceive('findPrice')
        ->twice()
        ->with('price_starter')
        ->andReturn(planSyncStripePrice());
    $catalogue->shouldReceive('updateProduct')
        ->once()
        ->withArgs(fn (SubscriptionPlan $given, string $productId): bool => $given->is($plan)
            && $given->name === 'Starter Lite'
            && $productId === 'prod_legacy');
    $catalogue->shouldNotReceive('createProduct');
    $catalogue->shouldNotReceive('createPrice');
    $catalogue->shouldNotReceive('archiveProduct');
    $catalogue->shouldNotReceive('archivePrice');
    $this->app->instance(StripeCatalogue::class, $catalogue);

    $this->actingAs(User::factory()->admin()->create())
        ->put(route('admin.plans.update', $plan), planEditPayload($plan, ['name' => 'Starter Lite']))
        ->assertRedirect(route('admin.plans.index'))
        ->assertSessionHasNoErrors();

    $fresh = $plan->refresh();

    expect($fresh->name)->toBe('Starter Lite')
        ->and($fresh->stripe_product_id)->toBe('prod_legacy')
        ->and($fresh->stripe_price_id)->toBe('price_starter')
        ->and(SubscriptionPlanPrice::query()->where('subscription_plan_id', $plan->id)->count())->toBe(1)
        ->and(SubscriptionPlanPrice::query()->where('stripe_price_id', 'price_starter')->value('amount_cents'))->toBe(500);

    Queue::assertNotPushed(MovePlanSubscribersToCurrentPrice::class);
});

it('replaces an incompatible legacy Stripe price', function (array $priceOverrides): void {
    Queue::fake();

    $plan = billingPlan('starter');
    $catalogue = Mockery::mock(StripeCatalogue::class);
    $catalogue->shouldReceive('findPrice')
        ->twice()
        ->with('price_starter')
        ->andReturn(planSyncStripePrice($priceOverrides));
    $catalogue->shouldReceive('updateProduct')
        ->once()
        ->withArgs(fn (SubscriptionPlan $given, string $productId): bool => $given->is($plan) && $productId === 'prod_legacy');
    $catalogue->shouldReceive('createPrice')
        ->once()
        ->withArgs(fn (SubscriptionPlan $given, int $amountCents, ?string $previous): bool => $given->is($plan)
            && $given->stripe_product_id === 'prod_legacy'
            && $amountCents === 500
            && $previous === 'price_starter')
        ->andReturn('price_starter_v2');
    $catalogue->shouldNotReceive('createProduct');
    $catalogue->shouldNotReceive('archiveProduct');
    $catalogue->shouldNotReceive('archivePrice');
    $this->app->instance(StripeCatalogue::class, $catalogue);

    $this->actingAs(User::factory()->admin()->create())
        ->put(route('admin.plans.update', $plan), planEditPayload($plan, ['name' => 'Starter Lite']))
        ->assertRedirect(route('admin.plans.index'))
        ->assertSessionHasNoErrors();

    $fresh = $plan->refresh();

    expect($fresh->stripe_product_id)->toBe('prod_legacy')
        ->and($fresh->stripe_price_id)->toBe('price_starter_v2')
        ->and(SubscriptionPlanPrice::query()->where('stripe_price_id', 'price_starter')->exists())->toBeTrue()
        ->and(SubscriptionPlanPrice::query()->where('stripe_price_id', 'price_starter')->value('archived_at'))->toBeNull()
        ->and(SubscriptionPlanPrice::query()->where('stripe_price_id', 'price_starter_v2')->value('amount_cents'))->toBe(500);

    Queue::assertPushed(MovePlanSubscribersToCurrentPrice::class, fn (MovePlanSubscribersToCurrentPrice $job): bool => $job->planId === $plan->id);
})->with([
    'different amount' => [['unit_amount' => 700]],
    'not monthly' => [['recurring' => ['interval' => 'year', 'interval_count' => 1]]],
    'archived price' => [['active' => false]],
    'different currency' => [['currency' => 'eur']],
]);

it('creates a new product and price when the legacy Stripe price no longer exists', function (): void {
    Queue::fake();

    $plan = billingPlan('starter');
    $catalogue = Mockery::mock(StripeCatalogue::class);
    $catalogue->shouldReceive('findPrice')->twice()->with('price_starter')->andReturn(null);
    $catalogue->shouldReceive('createProduct')->once()->andReturn('prod_new');
    $catalogue->shouldReceive('createPrice')
        ->once()
        ->withArgs(fn (SubscriptionPlan $given, int $amountCents, ?string $previous): bool => $given->is($plan)
            && $given->stripe_product_id === 'prod_new'
            && $amountCents === 500
            && $previous === 'price_starter')
        ->andReturn('price_starter_v2');
    $catalogue->shouldNotReceive('updateProduct');
    $catalogue->shouldNotReceive('archiveProduct');
    $catalogue->shouldNotReceive('archivePrice');
    $this->app->instance(StripeCatalogue::class, $catalogue);

    $this->actingAs(User::factory()->admin()->create())
        ->put(route('admin.plans.update', $plan), planEditPayload($plan, ['name' => 'Starter Lite']))
        ->assertRedirect(route('admin.plans.index'))
        ->assertSessionHasNoErrors();

    $fresh = $plan->refresh();

    expect($fresh->stripe_product_id)->toBe('prod_new')
        ->and($fresh->stripe_price_id)->toBe('price_starter_v2')
        ->and(SubscriptionPlanPrice::query()->where('stripe_price_id', 'price_starter')->exists())->toBeTrue()
        ->and(SubscriptionPlanPrice::query()->where('stripe_price_id', 'price_starter_v2')->value('amount_cents'))->toBe(500);

    Queue::assertPushed(MovePlanSubscribersToCurrentPrice::class);
});

it('provisions a product and price for a plan that has no price yet', function (): void {
    Queue::fake();

    $plan = billingPlan('starter');
    unconfigureBillingPlan($plan);
    $plan->refresh();

    $catalogue = Mockery::mock(StripeCatalogue::class);
    $catalogue->shouldReceive('createProduct')->once()->andReturn('prod_new');
    $catalogue->shouldReceive('createPrice')
        ->once()
        ->withArgs(fn (SubscriptionPlan $given, int $amountCents, ?string $previous): bool => $given->is($plan)
            && $given->stripe_product_id === 'prod_new'
            && $amountCents === 500
            && $previous === null)
        ->andReturn('price_new');
    $catalogue->shouldNotReceive('updateProduct');
    $catalogue->shouldNotReceive('findPrice');
    $this->app->instance(StripeCatalogue::class, $catalogue);

    $this->actingAs(User::factory()->admin()->create())
        ->put(route('admin.plans.update', $plan), planEditPayload($plan))
        ->assertRedirect(route('admin.plans.index'))
        ->assertSessionHasNoErrors();

    $fresh = $plan->refresh();

    expect($fresh->stripe_product_id)->toBe('prod_new')
        ->and($fresh->stripe_price_id)->toBe('price_new')
        ->and(SubscriptionPlanPrice::query()->where('subscription_plan_id', $plan->id)->count())->toBe(1)
        ->and(SubscriptionPlanPrice::query()->where('stripe_price_id', 'price_new')->value('amount_cents'))->toBe(500);

    Queue::assertPushed(MovePlanSubscribersToCurrentPrice::class);
});

it('upserts the old pointer into the ledger before repointing to a new price', function (): void {
    Queue::fake();

    $plan = planSyncConfiguredPlan();
    $plan->prices()->delete();

    $catalogue = Mockery::mock(StripeCatalogue::class);
    $catalogue->shouldReceive('findPrice')->once()->with('price_starter')->andReturn(planSyncStripePrice(['product' => 'prod_starter']));
    $catalogue->shouldReceive('createPrice')->once()->andReturn('price_starter_v2');
    $this->app->instance(StripeCatalogue::class, $catalogue);

    $this->actingAs(User::factory()->admin()->create())
        ->put(route('admin.plans.update', $plan), planEditPayload($plan, ['price' => '6.00']))
        ->assertRedirect(route('admin.plans.index'))
        ->assertSessionHasNoErrors();

    expect(SubscriptionPlanPrice::query()->where('stripe_price_id', 'price_starter')->value('amount_cents'))->toBe(500)
        ->and(SubscriptionPlanPrice::query()->where('stripe_price_id', 'price_starter')->value('archived_at'))->toBeNull()
        ->and(SubscriptionPlanPrice::query()->where('stripe_price_id', 'price_starter_v2')->value('amount_cents'))->toBe(600);
});

it('archives unarchived prices, the current price and the product before deleting a plan', function (): void {
    $plan = planSyncConfiguredPlan();
    $plan->forceFill(['stripe_product_id' => 'prod_starter'])->save();
    SubscriptionPlanPrice::query()->create([
        'subscription_plan_id' => $plan->id,
        'stripe_price_id' => 'price_starter_v2',
        'amount_cents' => 600,
        'currency' => 'usd',
        'interval' => 'month',
    ]);
    SubscriptionPlanPrice::query()->create([
        'subscription_plan_id' => $plan->id,
        'stripe_price_id' => 'price_starter_v1',
        'amount_cents' => 400,
        'currency' => 'usd',
        'interval' => 'month',
        'archived_at' => now()->subDay(),
    ]);

    $catalogue = Mockery::mock(StripeCatalogue::class);
    $catalogue->shouldReceive('archivePrice')
        ->once()
        ->with('price_starter')
        ->ordered()
        ->andReturnUsing(function () use ($plan): void {
            expect(SubscriptionPlan::query()->whereKey($plan->id)->exists())->toBeTrue();
        });
    $catalogue->shouldReceive('archivePrice')
        ->once()
        ->with('price_starter_v2')
        ->ordered();
    $catalogue->shouldReceive('archivePrice')->never()->with('price_starter_v1');
    $catalogue->shouldReceive('archiveProduct')
        ->once()
        ->with('prod_starter')
        ->ordered();
    $this->app->instance(StripeCatalogue::class, $catalogue);

    $this->actingAs(User::factory()->admin()->create())
        ->delete(route('admin.plans.delete', $plan))
        ->assertRedirect(route('admin.plans.index'))
        ->assertSessionHasNoErrors()
        ->assertSessionHas('success', 'Starter has been deleted.');

    expect(SubscriptionPlan::query()->whereKey($plan->id)->exists())->toBeFalse()
        ->and(PlanFeature::query()->where('subscription_plan_id', $plan->id)->exists())->toBeFalse()
        ->and(AuditLog::query()->where('event', 'admin.plan.deleted')->count())->toBe(1);
});

it('keeps the plan and its features when Stripe rejects archiving on delete', function (string $failingCall): void {
    $plan = planSyncConfiguredPlan();
    $plan->forceFill(['stripe_product_id' => 'prod_starter'])->save();
    $featuresBefore = $plan->features()->pluck('body')->all();

    $catalogue = Mockery::mock(StripeCatalogue::class);

    if ($failingCall === 'price') {
        $catalogue->shouldReceive('archivePrice')->once()->with('price_starter')->andThrow(new RuntimeException('Stripe unavailable'));
        $catalogue->shouldReceive('archiveProduct')->never();
    } else {
        $catalogue->shouldReceive('archivePrice')->once()->with('price_starter')->andReturnNull();
        $catalogue->shouldReceive('archiveProduct')->once()->with('prod_starter')->andThrow(new RuntimeException('Stripe unavailable'));
    }

    $this->app->instance(StripeCatalogue::class, $catalogue);

    $this->actingAs(User::factory()->admin()->create())
        ->delete(route('admin.plans.delete', $plan))
        ->assertSessionHasErrors(['stripe' => 'Stripe rejected the plan deletion, so nothing was deleted. Check the Stripe connection and try again.']);

    expect(SubscriptionPlan::query()->whereKey($plan->id)->exists())->toBeTrue()
        ->and($plan->features()->pluck('body')->all())->toBe($featuresBefore)
        ->and($plan->prices()->count())->toBe(1)
        ->and(AuditLog::query()->where('event', 'admin.plan.deleted')->count())->toBe(0);
})->with([
    'price archive fails' => ['price'],
    'product archive fails' => ['product'],
]);

it('reports synced, pending, failed and unconfigured plans on the admin screen', function (): void {
    $unconfigured = SubscriptionPlan::factory()->unconfigured()->create([
        'slug' => 'team',
        'name' => 'Team',
        'sort_order' => 99,
    ]);

    $plus = billingPlan('plus');
    SubscriptionPlanPrice::query()->create([
        'subscription_plan_id' => $plus->id,
        'stripe_price_id' => 'price_plus_v1',
        'amount_cents' => 1200,
        'currency' => 'usd',
        'interval' => 'month',
    ]);
    $renewing = User::factory()->create(['stripe_id' => 'cus_old_plus']);
    $renewing->subscriptions()->create([
        'type' => 'default',
        'stripe_id' => 'sub_old_plus',
        'stripe_status' => 'active',
        'stripe_price' => 'price_plus_v1',
    ]);

    $pro = billingPlan('pro');
    SubscriptionPlanPrice::query()->create([
        'subscription_plan_id' => $pro->id,
        'stripe_price_id' => 'price_pro_v1',
        'amount_cents' => 2500,
        'currency' => 'usd',
        'interval' => 'month',
    ]);
    $failedSubscriber = User::factory()->create(['stripe_id' => 'cus_old_pro']);
    $failedSubscriber->subscriptions()->create([
        'type' => 'default',
        'stripe_id' => 'sub_old_pro',
        'stripe_status' => 'active',
        'stripe_price' => 'price_pro_v1',
    ]);
    $pro->forceFill([
        'stripe_sync_failed_at' => now(),
        'stripe_sync_error' => 'Stripe unavailable',
    ])->save();

    $this->actingAs(User::factory()->admin()->create())
        ->get(route('admin.plans.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page): Assert => $page
            ->component('admin/Plans')
            ->where('plans.0.slug', 'starter')
            ->where('plans.0.sync_state', 'synced')
            ->where('plans.0.pending_price_moves', 0)
            ->where('plans.1.slug', 'plus')
            ->where('plans.1.sync_state', 'pending')
            ->where('plans.1.pending_price_moves', 1)
            ->where('plans.2.slug', 'pro')
            ->where('plans.2.sync_state', 'failed')
            ->where('plans.2.pending_price_moves', 1)
            ->where('plans.3.slug', 'team')
            ->where('plans.3.id', $unconfigured->id)
            ->where('plans.3.sync_state', 'unconfigured')
            ->where('plans.3.pending_price_moves', 0));
});

it('leaves Stripe alone when a plan is deactivated', function (): void {
    $plan = planSyncConfiguredPlan();

    $catalogue = Mockery::mock(StripeCatalogue::class);
    $catalogue->shouldNotReceive('createProduct');
    $catalogue->shouldNotReceive('updateProduct');
    $catalogue->shouldNotReceive('findPrice');
    $catalogue->shouldNotReceive('createPrice');
    $catalogue->shouldNotReceive('archivePrice');
    $catalogue->shouldNotReceive('archiveProduct');
    $this->app->instance(StripeCatalogue::class, $catalogue);

    $this->actingAs(User::factory()->admin()->create())
        ->put(route('admin.plans.active.update', $plan), ['is_active' => false])
        ->assertRedirect(route('admin.plans.index'))
        ->assertSessionHasNoErrors();

    expect($plan->refresh()->is_active)->toBeFalse()
        ->and($plan->stripe_product_id)->toBe('prod_starter')
        ->and($plan->stripe_price_id)->toBe('price_starter')
        ->and($plan->prices()->whereNull('archived_at')->count())->toBe(1);
});
