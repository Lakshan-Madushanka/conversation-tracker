<?php

declare(strict_types=1);

use App\Models\User;
use App\Support\Turnstile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;

it('bypasses the challenge in local/testing when no secret is set', function (): void {
    config(['services.turnstile.secret_key' => null]);

    expect(app(Turnstile::class)->passes(null, '127.0.0.1'))->toBeTrue();
});

it('fails closed outside local/testing when no secret is set', function (): void {
    $this->app['env'] = 'production';
    config(['services.turnstile.secret_key' => null]);

    expect(app(Turnstile::class)->passes('any-token', '127.0.0.1'))->toBeFalse();
});

it('accepts a token Cloudflare confirms', function (): void {
    config(['services.turnstile.secret_key' => 'a-secret']);
    Http::fake([
        'challenges.cloudflare.com/*' => Http::response(['success' => true]),
    ]);

    expect(app(Turnstile::class)->passes('a-token', '127.0.0.1'))->toBeTrue();

    Http::assertSent(fn ($request): bool => $request->url() === 'https://challenges.cloudflare.com/turnstile/v0/siteverify'
        && $request['secret'] === 'a-secret'
        && $request['response'] === 'a-token'
        && $request['remoteip'] === '127.0.0.1');
});

it('rejects a token Cloudflare refuses', function (): void {
    config(['services.turnstile.secret_key' => 'a-secret']);
    Http::fake([
        'challenges.cloudflare.com/*' => Http::response([
            'success' => false,
            'error-codes' => ['invalid-input-response'],
        ]),
    ]);

    expect(app(Turnstile::class)->passes('a-token', '127.0.0.1'))->toBeFalse();
});

it('rejects a token when the verification call fails', function (): void {
    config(['services.turnstile.secret_key' => 'a-secret']);
    Http::fake([
        'challenges.cloudflare.com/*' => Http::response('unavailable', 503),
    ]);

    expect(app(Turnstile::class)->passes('a-token', '127.0.0.1'))->toBeFalse();
});

it('requires a token once a secret is configured', function (): void {
    config(['services.turnstile.secret_key' => 'a-secret']);
    Http::fake();

    expect(app(Turnstile::class)->passes(null, '127.0.0.1'))->toBeFalse();

    Http::assertNothingSent();
});

it('refuses a registration whose challenge was rejected', function (): void {
    config(['services.turnstile.secret_key' => 'a-secret']);
    Http::fake([
        'challenges.cloudflare.com/*' => Http::response([
            'success' => false,
            'error-codes' => ['invalid-input-response'],
        ]),
    ]);

    asGuest();

    $this->post(route('register.store'), [
        'name' => 'Challenged Learner',
        'email' => 'challenged@example.com',
        'password' => 'secret-password',
        'password_confirmation' => 'secret-password',
        'cf-turnstile-response' => 'a-refused-token',
    ])->assertSessionHasErrors([
        'cf-turnstile-response' => 'We could not check that you are human. Please try again.',
    ]);

    expect(User::query()->where('email', 'challenged@example.com')->exists())->toBeFalse();

    $this->assertGuest();
});

it('creates the account when the challenge is accepted', function (): void {
    Notification::fake();

    config(['services.turnstile.secret_key' => 'a-secret']);
    Http::fake([
        'challenges.cloudflare.com/*' => Http::response(['success' => true]),
    ]);

    asGuest();

    $this->post(route('register.store'), [
        'name' => 'Cleared Learner',
        'email' => 'cleared@example.com',
        'password' => 'secret-password',
        'password_confirmation' => 'secret-password',
        'cf-turnstile-response' => 'an-accepted-token',
    ])->assertRedirect(route('verification.notice'));

    expect(User::query()->where('email', 'cleared@example.com')->exists())->toBeTrue();

    Http::assertSent(fn ($request): bool => $request['response'] === 'an-accepted-token');
});
