<?php

declare(strict_types=1);

use App\Actions\Finance\SnapshotSubscriptionMetrics;
use App\Enums\AiFeature;
use App\Enums\CreditGrantType;
use App\Http\Middleware\HandleInertiaRequests;
use App\Models\AiModel;
use App\Models\CreditGrant;
use App\Models\DailyFinancial;
use App\Models\SubscriptionPlan;
use App\Models\SubscriptionPlanPrice;
use App\Models\Usage;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Carbon;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Cashier\Subscription;

/**
 * Point a plan at a new monthly price while its old ledger row stays linked.
 */
function changeCataloguePrice(SubscriptionPlan $plan, string $newPriceId, int $newAmountCents): SubscriptionPlan
{
    SubscriptionPlanPrice::query()->create([
        'subscription_plan_id' => $plan->id,
        'stripe_price_id' => $newPriceId,
        'amount_cents' => $newAmountCents,
        'currency' => 'usd',
        'interval' => 'month',
    ]);

    $plan->forceFill([
        'stripe_price_id' => $newPriceId,
        'price_cents' => $newAmountCents,
    ])->save();

    return $plan->refresh();
}

/** A paying subscriber on a specific Stripe price, optionally renewing soon. */
function historySubscriber(SubscriptionPlan $plan, string $priceId, ?Carbon $periodEnd = null): User
{
    $user = User::factory()->create(['stripe_id' => 'cus_'.uniqid()]);

    $user->subscriptions()->create([
        'type' => 'default',
        'stripe_id' => 'sub_'.uniqid(),
        'stripe_status' => 'active',
        'stripe_price' => $priceId,
    ]);

    if ($periodEnd instanceof Carbon) {
        CreditGrant::query()->forceCreate([
            'user_id' => $user->getKey(),
            'type' => CreditGrantType::Plan,
            'credits' => '500',
            'credits_remaining' => '500',
            'credit_value' => '0.01',
            'expires_at' => $periodEnd,
        ]);
    }

    return $user;
}

/** Opens the subscribers directory with Inertia JSON headers. */
function openHistoryDirectory(array $query = []): TestResponse
{
    return test()->actingAs(User::factory()->admin()->create())
        ->get(route('admin.subscribers.index', $query), [
            'X-Inertia' => 'true',
            'X-Inertia-Version' => app(HandleInertiaRequests::class)->version(request()),
        ]);
}

it('counts an old-price subscriber, locks edits and blocks deactivation and deletion', function (): void {
    $plan = changeCataloguePrice(billingPlan('starter'), 'price_starter_v2', 600);
    historySubscriber($plan, 'price_starter', Carbon::now()->addDays(3));

    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)
        ->get(route('admin.plans.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page): Assert => $page
            ->where('plans.0.subscribers', 1)
            ->where('plans.0.editable', false));

    $this->actingAs($admin)
        ->put(route('admin.plans.update', $plan), [
            'name' => 'Starter',
            'price' => '6.00',
            'credits' => 500,
            'credit_value' => '0.01',
            'features' => ['500 credits'],
        ])
        ->assertSessionHasErrors('name');

    $this->actingAs($admin)
        ->put(route('admin.plans.active.update', $plan), ['is_active' => false])
        ->assertSessionHasErrors('is_active');

    $this->actingAs($admin)
        ->delete(route('admin.plans.delete', $plan))
        ->assertSessionHasErrors('plan');

    expect($plan->refresh()->price_cents)->toBe(600)
        ->and($plan->is_active)->toBeTrue()
        ->and(SubscriptionPlan::query()->whereKey($plan->id)->exists())->toBeTrue();
});

it('lists an old-price subscriber under the plan, excludes it from no-plan, and shows detail', function (): void {
    $plan = changeCataloguePrice(billingPlan('starter'), 'price_starter_v2', 600);
    $old = historySubscriber($plan, 'price_starter');
    $unseen = historySubscriber($plan, 'price_unseen');

    $response = openHistoryDirectory(['status' => 'all'])->assertOk();
    $rows = collect($response->json('props.subscribers.data'))->keyBy('id');

    expect($rows[$old->id]['plan_slug'])->toBe('starter')
        ->and($rows[$old->id]['plan_name'])->toBe('Starter');

    $starterIds = array_column(
        openHistoryDirectory(['status' => 'all', 'plan' => 'starter'])->assertOk()->json('props.subscribers.data'),
        'id',
    );
    $noPlanIds = array_column(
        openHistoryDirectory(['status' => 'all', 'plan' => 'none'])->assertOk()->json('props.subscribers.data'),
        'id',
    );

    $plans = collect($response->json('props.summary.plans'))->keyBy('slug');

    expect($starterIds)->toContain($old->id)
        ->and($starterIds)->not->toContain($unseen->id)
        ->and($noPlanIds)->not->toContain($old->id)
        ->and($noPlanIds)->toContain($unseen->id)
        ->and($plans['starter']['members'])->toBe(1);

    $detail = $this->actingAs(User::factory()->admin()->create())
        ->getJson(route('admin.subscribers.show', $old))
        ->assertOk()
        ->json('data');

    expect($detail['plan'])->toBe(['slug' => 'starter', 'name' => 'Starter'])
        ->and($detail['subscriptions'][0]['plan'])->toBe(['slug' => 'starter', 'name' => 'Starter']);
});

it('values mixed old and new price subscribers at their own amounts in dashboard MRR', function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-12-16 10:00:00'));

    $plan = changeCataloguePrice(billingPlan('starter'), 'price_starter_v2', 600);
    historySubscriber($plan, 'price_starter');
    historySubscriber($plan, 'price_starter_v2');

    $this->actingAs(User::factory()->admin()->create())
        ->get(route('admin.finance.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page): Assert => $page
            ->where('subscriptions.mrr_cents', 1100));
});

it('values mixed-price subscribers in the nightly subscription snapshot', function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-06-15 12:00:00'));
    $date = CarbonImmutable::parse('2026-06-10')->startOfDay();
    $before = $date->subMonth();

    $plan = changeCataloguePrice(billingPlan('starter'), 'price_starter_v2', 600);
    historySubscriber($plan, 'price_starter');
    historySubscriber($plan, 'price_starter_v2');

    User::query()->update(['created_at' => $before]);
    Subscription::query()->update(['created_at' => $before, 'updated_at' => $before]);

    $snapshot = app(SnapshotSubscriptionMetrics::class)->handle($date);

    expect($snapshot->mrr_cents)->toBe(1100)
        ->and($snapshot->active_subscribers)->toBe(2);
});

it('attributes usage on a superseded price to its plan', function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-06-15 12:00:00'));

    $plan = changeCataloguePrice(billingPlan('starter'), 'price_starter_v2', 600);
    $user = historySubscriber($plan, 'price_starter');
    $subscription = $user->subscriptions()->firstOrFail();
    $model = AiModel::factory()->gemini()->create();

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

    $this->artisan('finance:aggregate', ['--date' => '2026-06-15'])->assertSuccessful();

    $row = DailyFinancial::query()
        ->whereDate('date', '2026-06-15')
        ->where('plan', 'starter')
        ->where('feature', AiFeature::RolePlayQuestion->value)
        ->sole();

    expect($row->ai_cost_cents)->toBe(50)
        ->and($row->platform_charge_cents)->toBe(30)
        ->and((float) $row->credits_used)->toBe(50.0);
});
