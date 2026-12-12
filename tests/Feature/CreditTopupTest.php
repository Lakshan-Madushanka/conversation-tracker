<?php

declare(strict_types=1);

use App\Enums\CreditGrantType;
use App\Http\Controllers\TopupController;
use App\Models\CreditGrant;
use App\Models\User;
use App\Support\StripeBilling;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Carbon;
use Mockery\MockInterface;

beforeEach(function (): void {
    config([
        'cashier.webhook.secret' => 'whsec_test',
        'billing.plans.starter.stripe_price_id' => 'price_starter',
        'billing.plans.plus.stripe_price_id' => 'price_plus',
        'billing.plans.pro.stripe_price_id' => 'price_pro',
    ]);
});

afterEach(function (): void {
    Carbon::setTestNow();
});

it('sends a learner at the plan credit limit to Stripe Checkout', function (): void {
    $this->freezeTime();

    $user = User::factory()->premium()->create();
    CreditGrant::factory()->for($user)->trial()->remaining(0)->create();

    $this->actingAs($user);

    $this->mock(StripeBilling::class, function (MockInterface $mock) use ($user): void {
        $mock->shouldReceive('topup')
            ->once()
            ->withArgs(fn (
                User $given,
                string $successUrl,
                string $cancelUrl,
            ): bool => $given->is($user)
                && str_contains($successUrl, 'topup=success')
                && str_contains($cancelUrl, 'topup=cancelled'))
            ->andReturn(new RedirectResponse('https://checkout.stripe.com/c/topup'));
    });

    $this->post(route('billing.topup'))
        ->assertRedirect('https://checkout.stripe.com/c/topup');
});

it('offers a top-up only once the plan allowance is actually spent', function (): void {
    $user = User::factory()->premium()->create();
    CreditGrant::factory()->for($user)->trial()->remaining(10)->create();

    $this->actingAs($user);

    $this->mock(StripeBilling::class, function (MockInterface $mock): void {
        $mock->shouldNotReceive('topup');
    });

    $this->post(route('billing.topup'))->assertSessionHasErrors('topup');
});

it('refuses a top-up without premium access', function (): void {
    $user = User::factory()->create();

    $this->actingAs($user);

    $this->mock(StripeBilling::class, function (MockInterface $mock): void {
        $mock->shouldNotReceive('topup');
    });

    $this->post(route('billing.topup'))->assertSessionHasErrors('topup');
});

it('funds the top-up only when Stripe says the payment completed', function (): void {
    $this->freezeTime();

    $user = User::factory()->premium()->create();
    $user->forceFill(['stripe_id' => 'cus_topup'])->save();

    $body = json_encode(stripeEvent('evt_topup', 'checkout.session.completed', [
        'id' => 'cs_topup_1',
        'customer' => 'cus_topup',
        'metadata' => ['purpose' => 'topup'],
    ]));

    postStripeWebhook($body, stripeSignature($body))->assertOk();

    $grant = CreditGrant::query()->ownedBy($user->id)->sole();

    expect($grant->type)->toBe(CreditGrantType::Topup)
        ->and($grant->credits)->toBe('75.00000000')
        ->and($grant->credit_value)->toBe('0.01000000')
        ->and($grant->stripe_ref)->toBe('cs_topup_1')
        ->and($grant->expires_at->toDateTimeString())
        ->toBe($user->trial_ends_at->toDateTimeString());

    // A replay under a fresh event id must not fund the session twice.
    $replay = json_encode(stripeEvent('evt_topup_again', 'checkout.session.completed', [
        'id' => 'cs_topup_1',
        'customer' => 'cus_topup',
        'metadata' => ['purpose' => 'topup'],
    ]));

    postStripeWebhook($replay, stripeSignature($replay))->assertOk();

    expect(CreditGrant::query()->ownedBy($user->id)->count())->toBe(1);
});

it('ignores checkout sessions that are not top-ups', function (): void {
    $user = User::factory()->create(['stripe_id' => 'cus_sub']);

    $body = json_encode(stripeEvent('evt_subscription', 'checkout.session.completed', [
        'id' => 'cs_subscription',
        'customer' => 'cus_sub',
        'metadata' => ['plan' => 'starter'],
    ]));

    postStripeWebhook($body, stripeSignature($body))->assertOk();

    expect(CreditGrant::query()->count())->toBe(0);
});

it('throttles top-up writes like the other billing actions', function (): void {
    $route = collect(app('router')->getRoutes())
        ->first(fn ($r): bool => $r->getActionName() === TopupController::class);

    expect($route->gatherMiddleware())->toContain('throttle:billing-writes');
});
