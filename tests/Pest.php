<?php

declare(strict_types=1);

use App\Models\SubscriptionPlan;
use App\Models\SubscriptionPlanPrice;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Testing\TestResponse;
use PragmaRX\Google2FA\Google2FA;
use Tests\TestCase;

/*
|--------------------------------------------------------------------------
| Test Case
|--------------------------------------------------------------------------
|
| The closure you provide to your test functions is always bound to a specific PHPUnit test
| case class. By default, that class is "PHPUnit\Framework\TestCase". Of course, you may
| need to change it using the "pest()" function to bind different classes or traits.
|
*/

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->in('Feature');

/*
|--------------------------------------------------------------------------
| Defaults
|--------------------------------------------------------------------------
|
| Every feature test starts signed in as a verified learner, because the
| learning screens require one. Auth tests call asGuest() (or sign in as
| someone else) to test the boundary itself.
|
*/

pest()->beforeEach(function (): void {
    $this->actingAs(User::factory()->premium()->create());
    activateBillingPlans();
})->in('Feature');

/*
|--------------------------------------------------------------------------
| Expectations
|--------------------------------------------------------------------------
|
| When you're writing tests, you often need to check that values meet certain conditions. The
| "expect()" function gives you access to a set of "expectations" methods that you can use
| to assert different things. Of course, you may extend the Expectation API at any time.
|
*/

expect()->extend('toBeOne', fn () => $this->toBe(1));

/*
|--------------------------------------------------------------------------
| Functions
|--------------------------------------------------------------------------
|
| While Pest is very powerful out-of-the-box, you may have some testing code specific to your
| project that you don't want to repeat in every file. Here you can also expose helpers as
| global functions to help you to reduce the number of lines of code in your test files.
|
*/

function something(): void
{
    // ..
}

/**
 * Drop the default signed-in learner and any login left in the session, so
 * the next request is made as a guest.
 */
function asGuest(): void
{
    Auth::forgetGuards();

    app('session.store')->flush();
}

/**
 * Forget the attempts a named limiter has recorded for one key, so a test can
 * walk several paths that share a budget without tripping the throttle.
 */
function clearLimiter(string $limiter, string $key): void
{
    RateLimiter::clear(md5($limiter.$key));
    RateLimiter::clear($limiter.':'.$key);
}

/**
 * The six-digit code a base32 secret produces at a moment, so tests can pin the
 * clock instead of waiting for a real TOTP window.
 */
function totpCode(string $secret, ?int $unixSeconds = null): string
{
    return (new Google2FA)->oathTotp(
        $secret,
        intdiv($unixSeconds ?? now()->getTimestamp(), 30),
    );
}

/**
 * A Stripe event body.
 *
 * @param  array<string, mixed>  $object
 * @return array<string, mixed>
 */
function stripeEvent(string $id, string $type, array $object): array
{
    return [
        'id' => $id,
        'object' => 'event',
        'type' => $type,
        'data' => ['object' => $object],
    ];
}

/** The Stripe-Signature header for a raw body, as Stripe would send it. */
function stripeSignature(string $payload, string $secret = 'whsec_test'): string
{
    $timestamp = time();
    $signature = hash_hmac('sha256', $timestamp.'.'.$payload, $secret);

    return 't='.$timestamp.',v1='.$signature;
}

/** Posts a raw Stripe payload to the webhook with an optional signature. */
function postStripeWebhook(string $body, ?string $signature = null): TestResponse
{
    $server = ['CONTENT_TYPE' => 'application/json'];

    if ($signature !== null) {
        $server['HTTP_STRIPE_SIGNATURE'] = $signature;
    }

    return test()->call(
        'POST',
        route('cashier.webhook'),
        server: $server,
        content: $body,
    );
}

/**
 * Put the seeded catalogue into the state a set-up installation has: every
 * plan on sale, starter and plus mapped to their test prices, pro to
 * $proPriceId. Pass null for the old "pro has no Stripe price" default.
 */
function activateBillingPlans(?string $proPriceId = 'price_pro'): void
{
    SubscriptionPlan::query()->update(['is_active' => true]);

    foreach (['starter' => 'price_starter', 'plus' => 'price_plus', 'pro' => $proPriceId] as $slug => $priceId) {
        $plan = SubscriptionPlan::query()->where('slug', $slug)->sole();

        if ($priceId === null) {
            unconfigureBillingPlan($plan);

            continue;
        }

        $plan->forceFill(['stripe_price_id' => $priceId])->save();

        SubscriptionPlanPrice::query()->updateOrCreate(
            ['stripe_price_id' => $priceId],
            [
                'subscription_plan_id' => $plan->id,
                'amount_cents' => $plan->price_cents,
                'currency' => 'usd',
                'interval' => 'month',
                'archived_at' => null,
            ],
        );
    }
}

/** Clear a plan's Stripe pointer and ledger rows together. */
function unconfigureBillingPlan(SubscriptionPlan|string $plan): void
{
    $plan = $plan instanceof SubscriptionPlan ? $plan : billingPlan($plan);

    $plan->prices()->delete();
    $plan->forceFill(['stripe_price_id' => null])->save();
}

/** A seeded plan by slug, freshly loaded. */
function billingPlan(string $slug): SubscriptionPlan
{
    return SubscriptionPlan::query()->where('slug', $slug)->sole();
}
