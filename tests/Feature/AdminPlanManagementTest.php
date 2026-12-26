<?php

declare(strict_types=1);

use App\Enums\CreditGrantType;
use App\Models\AuditLog;
use App\Models\CreditGrant;
use App\Models\PlanFeature;
use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Support\StripeCatalogue;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia as Assert;

/**
 * Fake the plan catalogue calls so a create request never reaches Stripe.
 */
function fakePlanCatalogueForCreate(): void
{
    $catalogue = Mockery::mock(StripeCatalogue::class);
    $catalogue->shouldReceive('createProduct')
        ->andReturnUsing(fn (SubscriptionPlan $plan): string => 'prod_'.$plan->slug);
    $catalogue->shouldReceive('createPrice')
        ->andReturnUsing(fn (SubscriptionPlan $plan, int $amountCents): string => 'price_'.$plan->slug.'_'.$amountCents);
    app()->instance(StripeCatalogue::class, $catalogue);
}

/**
 * Fake the catalogue calls made when an admin edits a seeded plan.
 */
function fakePlanCatalogueForUpdate(string $newPriceId = 'price_starter_v2'): void
{
    $catalogue = Mockery::mock(StripeCatalogue::class);
    $catalogue->shouldReceive('findPrice')
        ->andReturn([
            'active' => true,
            'currency' => 'usd',
            'unit_amount' => 500,
            'recurring' => ['interval' => 'month', 'interval_count' => 1],
            'product' => 'prod_legacy',
        ]);
    $catalogue->shouldReceive('updateProduct')->andReturnNull();
    $catalogue->shouldReceive('createProduct')->andReturn('prod_new');
    $catalogue->shouldReceive('createPrice')->andReturn($newPriceId);
    $catalogue->shouldReceive('archiveProduct')->andReturnNull();
    $catalogue->shouldReceive('archivePrice')->andReturnNull();
    app()->instance(StripeCatalogue::class, $catalogue);
}

/**
 * Fake the catalogue calls made when an admin deletes a seeded plan.
 */
function fakePlanCatalogueForDelete(): void
{
    $catalogue = Mockery::mock(StripeCatalogue::class);
    $catalogue->shouldReceive('archivePrice')->andReturnNull();
    $catalogue->shouldReceive('archiveProduct')->andReturnNull();
    app()->instance(StripeCatalogue::class, $catalogue);
}

/**
 * A paying subscription on a seeded plan, optionally ending its period on a
 * given day so a test can place a renewal inside or outside the window.
 */
function planSubscriber(SubscriptionPlan $plan, ?Carbon $periodEnd = null): User
{
    $user = User::factory()->create(['stripe_id' => 'cus_'.uniqid()]);

    $user->subscriptions()->create([
        'type' => 'default',
        'stripe_id' => 'sub_'.uniqid(),
        'stripe_status' => 'active',
        'stripe_price' => $plan->stripe_price_id,
    ]);

    if ($periodEnd instanceof Carbon) {
        CreditGrant::query()->forceCreate([
            'user_id' => $user->getKey(),
            'type' => CreditGrantType::Plan,
            'credits' => '10',
            'credits_remaining' => '10',
            'credit_value' => '0.01',
            'expires_at' => $periodEnd,
        ]);
    }

    return $user;
}

it('starts with the documented catalogue, deactivated and in order', function (): void {
    // The shared beforeEach activates the seeded plans; undo that to see
    // exactly what the migrations put there.
    SubscriptionPlan::query()->update(['is_active' => false]);

    $this->actingAs(User::factory()->admin()->create())
        ->get(route('admin.plans.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page): Assert => $page
            ->component('admin/Plans')
            ->where('offered', false)
            ->has('plans', 3)
            ->where('plans.0.slug', 'starter')
            ->where('plans.0.name', 'Starter')
            ->where('plans.0.label', 'Getting started')
            ->where('plans.0.is_active', false)
            ->where('plans.0.features.0', '500 practice credits each month')
            ->where('plans.2.slug', 'pro')
            ->has('commonFeatures', 10)
            ->where('commonFeatures.0', 'Everything in Free: sessions, notebooks, Collections, and your data export')
            ->where('commonFeatures.9', 'AI-Assisted Roleplay – Free Template-Based Roleplay Creation'));
});

it('refuses the screen to a learner', function (): void {
    $this->actingAs(User::factory()->create())
        ->get(route('admin.plans.index'))
        ->assertForbidden();

    $this->post(route('admin.plans.store'), [
        'name' => 'Trial',
        'price' => '9.00',
        'credits' => 900,
        'credit_value' => '0.01',
        'features' => ['900 credits'],
    ])->assertForbidden();
});

it('shows each plan with its switch state and no subscribers', function (): void {
    activateBillingPlans();

    $this->actingAs(User::factory()->admin()->create())
        ->get(route('admin.plans.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page): Assert => $page
            ->where('offered', true)
            ->where('plans.0.is_active', true)
            ->where('plans.0.subscribers', 0)
            ->where('plans.0.editable', true));
});

it('creates a deactivated plan with its ordered features and audits it', function (): void {
    fakePlanCatalogueForCreate();
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)
        ->post(route('admin.plans.store'), [
            'name' => 'Team',
            'label' => 'For study groups',
            'price' => '30.00',
            'credits' => 6000,
            'credit_value' => '0.005',
            'description' => 'Room for a full week of practice.',
            'features' => ['6,000 credits each month', 'Group review sessions'],
        ])
        ->assertRedirect(route('admin.plans.index'))
        ->assertSessionHas('success');

    $plan = SubscriptionPlan::query()->where('slug', 'team')->sole();

    expect($plan->price_cents)->toBe(3000)
        ->and($plan->credits)->toBe(6000)
        ->and($plan->credit_value)->toBe('0.005')
        ->and($plan->is_active)->toBeFalse()
        ->and($plan->features()->pluck('body')->all())
        ->toBe(['6,000 credits each month', 'Group review sessions']);

    $audit = AuditLog::query()->where('event', 'admin.plan.created')->sole();

    expect($audit->causer_id)->toBe($admin->id)
        ->and($audit->attribute_changes['attributes']['price_cents'])->toBe(3000);
});

it('mints a unique slug when two plans share a name', function (): void {
    fakePlanCatalogueForCreate();
    $admin = User::factory()->admin()->create();
    $payload = [
        'price' => '30.00',
        'credits' => 6000,
        'credit_value' => '0.005',
        'features' => ['credits'],
    ];

    $this->actingAs($admin)->post(route('admin.plans.store'), ['name' => 'Team', ...$payload])->assertRedirect();
    $this->actingAs($admin)->post(route('admin.plans.store'), ['name' => 'Team', ...$payload])->assertRedirect();

    expect(SubscriptionPlan::query()->where('slug', 'team')->exists())->toBeTrue()
        ->and(SubscriptionPlan::query()->where('slug', 'team-2')->exists())->toBeTrue();
});

it('rejects a plan without features or with a zero price', function (): void {
    $this->actingAs(User::factory()->admin()->create())
        ->post(route('admin.plans.store'), [
            'name' => 'Empty',
            'price' => '0',
            'credits' => 100,
            'credit_value' => '0.01',
            'features' => [],
        ])
        ->assertSessionHasErrors(['price', 'features']);

    expect(SubscriptionPlan::query()->where('slug', 'empty')->exists())->toBeFalse();
});

it('updates a plan and replaces its features in the saved order', function (): void {
    Queue::fake();
    fakePlanCatalogueForUpdate();
    $plan = billingPlan('starter');
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)
        ->put(route('admin.plans.update', $plan), [
            'name' => 'Starter Lite',
            'label' => 'A lighter start',
            'price' => '4.00',
            'credits' => 400,
            'credit_value' => '0.01',
            'description' => null,
            'features' => ['New top line', 'Second line', 'Third line'],
        ])
        ->assertRedirect(route('admin.plans.index'))
        ->assertSessionHas('success');

    $fresh = $plan->refresh();

    expect($fresh->slug)->toBe('starter')
        ->and($fresh->name)->toBe('Starter Lite')
        ->and($fresh->price_cents)->toBe(400)
        ->and($fresh->features->pluck('body')->all())
        ->toBe(['New top line', 'Second line', 'Third line']);

    $audit = AuditLog::query()->where('event', 'admin.plan.updated')->sole();

    expect($audit->attribute_changes['old']['price_cents'])->toBe(500)
        ->and($audit->attribute_changes['attributes']['price_cents'])->toBe(400);
});

it('locks the edit while a subscriber renews inside seven days', function (): void {
    $plan = billingPlan('starter');
    planSubscriber($plan, Carbon::now()->addDays(3));

    $this->actingAs(User::factory()->admin()->create())
        ->put(route('admin.plans.update', $plan), [
            'name' => 'Starter',
            'price' => '6.00',
            'credits' => 500,
            'credit_value' => '0.01',
            'features' => ['500 credits'],
        ])
        ->assertSessionHasErrors('name');

    expect($plan->refresh()->price_cents)->toBe(500);
});

it('allows the edit when the soonest renewal is past the window', function (): void {
    Queue::fake();
    fakePlanCatalogueForUpdate();
    $plan = billingPlan('starter');
    planSubscriber($plan, Carbon::now()->addDays(8));

    $this->actingAs(User::factory()->admin()->create())
        ->put(route('admin.plans.update', $plan), [
            'name' => 'Starter',
            'price' => '6.00',
            'credits' => 500,
            'credit_value' => '0.01',
            'features' => ['500 credits'],
        ])
        ->assertSessionHasNoErrors();

    expect($plan->refresh()->price_cents)->toBe(600);
});

it('activates and deactivates a plan through the switch', function (): void {
    $plan = billingPlan('pro');
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)
        ->put(route('admin.plans.active.update', $plan), ['is_active' => false])
        ->assertRedirect(route('admin.plans.index'))
        ->assertSessionHasNoErrors();

    expect($plan->refresh()->is_active)->toBeFalse();

    $this->actingAs($admin)
        ->put(route('admin.plans.active.update', $plan), ['is_active' => true])
        ->assertRedirect(route('admin.plans.index'))
        ->assertSessionHasNoErrors();

    expect($plan->refresh()->is_active)->toBeTrue();

    expect(AuditLog::query()->where('event', 'admin.plan.activated')->count())->toBe(1)
        ->and(AuditLog::query()->where('event', 'admin.plan.deactivated')->count())->toBe(1);
});

it('refuses to deactivate or delete a plan that still has subscribers', function (): void {
    $plan = billingPlan('starter');
    planSubscriber($plan);

    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)
        ->put(route('admin.plans.active.update', $plan), ['is_active' => false])
        ->assertSessionHasErrors('is_active');

    $this->actingAs($admin)
        ->delete(route('admin.plans.delete', $plan))
        ->assertSessionHasErrors('plan');

    expect($plan->refresh()->is_active)->toBeTrue()
        ->and(SubscriptionPlan::query()->whereKey($plan->id)->exists())->toBeTrue();
});

it('deletes a free plan and its features, recording the snapshot', function (): void {
    fakePlanCatalogueForDelete();
    $plan = billingPlan('plus');
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)
        ->delete(route('admin.plans.delete', $plan))
        ->assertRedirect(route('admin.plans.index'))
        ->assertSessionHas('success');

    expect(SubscriptionPlan::query()->whereKey($plan->id)->exists())->toBeFalse()
        ->and(PlanFeature::query()->where('subscription_plan_id', $plan->id)->exists())->toBeFalse();

    $audit = AuditLog::query()->where('event', 'admin.plan.deleted')->sole();

    expect($audit->attribute_changes['old']['slug'])->toBe('plus');
});

it('replaces the shared benefits and the learner page follows', function (): void {
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)
        ->put(route('admin.plans.commonBenefits.update'), [
            'features' => ['Everything in Free stays free', 'Cancel any time'],
        ])
        ->assertRedirect(route('admin.plans.index'))
        ->assertSessionHas('success');

    expect(PlanFeature::query()->common()->pluck('body')->all())
        ->toBe(['Everything in Free stays free', 'Cancel any time']);

    $learner = User::factory()->create();

    $this->actingAs($learner)
        ->get(route('plans.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page): Assert => $page
            ->has('common_features', 2)
            ->where('common_features.0', 'Everything in Free stays free'));
});
