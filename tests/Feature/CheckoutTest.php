<?php

declare(strict_types=1);

use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Models\UserAgreement;
use App\Support\StripeBilling;
use Illuminate\Http\RedirectResponse;
use Mockery\MockInterface;

beforeEach(function (): void {
    // Pro keeps its unconfigured state here, as on a fresh install.
    activateBillingPlans(proPriceId: null);
});

it('records the agreement and sends the learner to Stripe checkout', function (): void {
    $user = User::factory()->create();

    $this->actingAs($user);

    $this->mock(StripeBilling::class, function (MockInterface $mock) use ($user): void {
        $mock->shouldReceive('checkout')
            ->once()
            ->withArgs(fn (
                User $given,
                SubscriptionPlan $plan,
                string $successUrl,
                string $cancelUrl,
            ): bool => $given->is($user)
                && $plan->slug === 'starter'
                && str_contains($successUrl, 'checkout=success')
                && str_contains($cancelUrl, 'checkout=cancelled'))
            ->andReturn(new RedirectResponse('https://checkout.stripe.com/c/test'));
    });

    $this->post(route('billing.checkout'), [
        'plan' => 'starter',
        'accepted' => true,
    ])->assertRedirect('https://checkout.stripe.com/c/test');

    expect(UserAgreement::query()->count())->toBe(1);
});

it('uses an Inertia location response for Stripe checkout', function (): void {
    $user = User::factory()->create();

    $this->actingAs($user);

    $this->mock(StripeBilling::class, function (MockInterface $mock): void {
        $mock->shouldReceive('checkout')
            ->once()
            ->andReturn(new RedirectResponse('https://checkout.stripe.com/c/test'));
    });

    $this->withHeaders(['X-Inertia' => 'true'])
        ->post(route('billing.checkout'), [
            'plan' => 'starter',
            'accepted' => true,
        ])
        ->assertConflict()
        ->assertHeader('X-Inertia-Location', 'https://checkout.stripe.com/c/test');
});

it('creates nothing without the agreement checkbox', function (): void {
    $user = User::factory()->create();

    $this->actingAs($user);

    $this->mock(StripeBilling::class, function (MockInterface $mock): void {
        $mock->shouldNotReceive('checkout');
    });

    $this->post(route('billing.checkout'), ['plan' => 'starter'])
        ->assertSessionHasErrors('accepted');

    expect(UserAgreement::query()->count())->toBe(0);
});

it('refuses a plan with no Stripe price configured', function (): void {
    $user = User::factory()->create();

    $this->actingAs($user);

    $this->mock(StripeBilling::class, function (MockInterface $mock): void {
        $mock->shouldNotReceive('checkout');
    });

    $this->post(route('billing.checkout'), [
        'plan' => 'pro',
        'accepted' => true,
    ])->assertSessionHasErrors('plan');

    expect(UserAgreement::query()->count())->toBe(0);
});

it('refuses checkout to an account that already subscribes', function (): void {
    $user = User::factory()->create();

    $user->subscriptions()->create([
        'type' => 'default',
        'stripe_id' => 'sub_active',
        'stripe_status' => 'active',
        'stripe_price' => 'price_starter',
    ]);

    $this->actingAs($user);

    $this->mock(StripeBilling::class, function (MockInterface $mock): void {
        $mock->shouldNotReceive('checkout');
    });

    $this->post(route('billing.checkout'), [
        'plan' => 'plus',
        'accepted' => true,
    ])->assertSessionHasErrors('plan');

    expect(UserAgreement::query()->count())->toBe(0);
});

it('refuses checkout to a suspended account', function (): void {
    $user = User::factory()->suspended()->create();

    $this->actingAs($user);

    $this->mock(StripeBilling::class, function (MockInterface $mock): void {
        $mock->shouldNotReceive('checkout');
    });

    $this->post(route('billing.checkout'), [
        'plan' => 'starter',
        'accepted' => true,
    ])->assertSessionHasErrors('plan');

    expect(UserAgreement::query()->count())->toBe(0);
});

it('sends an unverified account to confirm its email first', function (): void {
    $user = User::factory()->unverified()->create();

    $this->actingAs($user);

    $this->post(route('billing.checkout'), [
        'plan' => 'starter',
        'accepted' => true,
    ])->assertRedirect(route('verification.notice'));

    expect(UserAgreement::query()->count())->toBe(0);
});
