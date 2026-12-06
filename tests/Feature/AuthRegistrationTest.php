<?php

declare(strict_types=1);

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;

it('creates an account, signs the learner in and sends a verification email', function (): void {
    Notification::fake();
    asGuest();

    $this->post(route('register.store'), [
        'name' => 'New Learner',
        'email' => 'NEW.Learner@Example.com',
        'password' => 'secret-password',
        'password_confirmation' => 'secret-password',
    ])->assertRedirect(route('verification.notice'));

    $learner = User::query()->where('email', 'new.learner@example.com')->sole();

    expect($learner->name)->toBe('New Learner')
        ->and($learner->password)->not->toBe('secret-password')
        ->and(Hash::check('secret-password', $learner->password))->toBeTrue()
        ->and($learner->hasVerifiedEmail())->toBeFalse()
        ->and($learner->role)->toBe(UserRole::Learner);

    $this->assertAuthenticatedAs($learner);
    Notification::assertSentTo($learner, VerifyEmail::class);
});

it('refuses a password that does not meet the policy', function (): void {
    asGuest();

    $this->post(route('register.store'), [
        'name' => 'Weak Learner',
        'email' => 'weak@example.com',
        'password' => 'short',
        'password_confirmation' => 'short',
    ])->assertSessionHasErrors('password');

    expect(User::query()->where('email', 'weak@example.com')->exists())->toBeFalse();
});

it('requires the password to be confirmed', function (): void {
    asGuest();

    $this->post(route('register.store'), [
        'name' => 'Mismatch Learner',
        'email' => 'mismatch@example.com',
        'password' => 'secret-password',
        'password_confirmation' => 'different-password',
    ])->assertSessionHasErrors('password');
});

it('refuses a duplicate email without saying the account exists', function (): void {
    User::factory()->create([
        'email' => 'taken@example.com',
    ]);

    asGuest();

    $response = $this->post(route('register.store'), [
        'name' => 'Second Learner',
        'email' => 'TAKEN@example.com',
        'password' => 'secret-password',
        'password_confirmation' => 'secret-password',
    ]);

    $response->assertSessionHasErrors('email');

    $message = session('errors')?->first('email') ?? '';

    expect($message)
        ->toContain('could not create your account')
        ->not->toContain('already')
        ->not->toContain('exists')
        ->not->toContain('taken');
    expect(User::query()->where('email', 'taken@example.com')->count())->toBe(1);
    expect(User::query()->count())->toBe(2);
    $this->assertGuest();
});

it('checks Turnstile remotely once a secret is configured', function (): void {
    Notification::fake();
    config(['services.turnstile.secret_key' => 'turnstile-secret']);
    Http::fake([
        'challenges.cloudflare.com/*' => Http::response(['success' => true]),
    ]);
    asGuest();

    $this->post(route('register.store'), [
        'name' => 'No Challenge',
        'email' => 'no-challenge@example.com',
        'password' => 'secret-password',
        'password_confirmation' => 'secret-password',
    ])->assertSessionHasErrors('cf-turnstile-response');

    expect(User::query()->where('email', 'no-challenge@example.com')->exists())->toBeFalse();

    $this->post(route('register.store'), [
        'name' => 'Checked Learner',
        'email' => 'checked@example.com',
        'password' => 'secret-password',
        'password_confirmation' => 'secret-password',
        'cf-turnstile-response' => 'valid-token',
    ])->assertRedirect(route('verification.notice'));

    Http::assertSent(fn ($request): bool => str_starts_with($request->url(), 'https://challenges.cloudflare.com/')
        && $request['response'] === 'valid-token'
        && $request['secret'] === 'turnstile-secret');
});

it('fails closed in production when no Turnstile secret is configured', function (): void {
    // A simulated production run skips no middleware and adds the stricter
    // password policy, so keep the network stubbed and the framework
    // middleware out of the way.
    $this->app['env'] = 'production';
    $this->withoutMiddleware();
    Http::fake();

    $this->post(route('register.store'), [
        'name' => 'Production Learner',
        'email' => 'production@example.com',
        'password' => 'Strong-Passw0rd!2026',
        'password_confirmation' => 'Strong-Passw0rd!2026',
    ])->assertRedirect();

    expect(session('errors')?->has('cf-turnstile-response'))->toBeTrue();
    expect(User::query()->where('email', 'production@example.com')->exists())->toBeFalse();
});

it('refuses a registration the human check rejects', function (): void {
    config(['services.turnstile.secret_key' => 'turnstile-secret']);
    Http::fake([
        'challenges.cloudflare.com/*' => Http::response(['success' => false]),
    ]);
    asGuest();

    $this->post(route('register.store'), [
        'name' => 'Rejected Learner',
        'email' => 'rejected@example.com',
        'password' => 'secret-password',
        'password_confirmation' => 'secret-password',
        'cf-turnstile-response' => 'rejected-token',
    ])->assertSessionHasErrors('cf-turnstile-response');

    expect(User::query()->where('email', 'rejected@example.com')->exists())->toBeFalse();
});
