<?php

declare(strict_types=1);

use App\Models\User;
use Database\Factories\UserFactory;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;

function twoFactorSignIn(string $email, bool $remember = false): TestResponse
{
    return test()->post(route('login.store'), [
        'email' => $email,
        'password' => 'secret-password',
        'remember' => $remember,
    ]);
}

function submitTwoFactorCode(string $code = '', string $recoveryCode = ''): TestResponse
{
    return test()->post(route('two-factor.challenge.store'), array_filter([
        'code' => $code,
        'recovery_code' => $recoveryCode,
    ], fn (string $value): bool => $value !== ''));
}

it('asks for the second factor without signing the learner in', function (): void {
    $learner = User::factory()->withTwoFactor()->create([
        'password' => 'secret-password',
    ]);

    asGuest();

    twoFactorSignIn($learner->email, true)
        ->assertRedirect(route('two-factor.challenge'))
        ->assertCookieMissing(Auth::guard('web')->getRecallerName());

    $this->assertGuest();

    expect(session('two_factor.user_id'))->toBe($learner->id);

    $response = $this->get(route('two-factor.challenge'))
        ->assertOk()
        ->assertInertia(fn (Assert $page): Assert => $page
            ->component('auth/TwoFactorChallenge')
            ->missing('secret'));

    expect($response->getContent())
        ->not->toContain(UserFactory::TWO_FACTOR_SECRET);
});

it('lands an admin on the overview after the second factor', function (): void {
    $this->freezeTime();

    $admin = User::factory()->admin()->withTwoFactor()->create([
        'password' => 'secret-password',
    ]);

    asGuest();

    twoFactorSignIn($admin->email)
        ->assertRedirect(route('two-factor.challenge'));

    submitTwoFactorCode(totpCode($admin->two_factor_secret))
        ->assertRedirect(route('admin.dashboard'));

    $this->assertAuthenticatedAs($admin);
});

it('accepts a current authenticator code and applies remember me afterwards', function (): void {
    $this->freezeTime();

    $learner = User::factory()->withTwoFactor()->create([
        'password' => 'secret-password',
    ]);

    asGuest();

    twoFactorSignIn($learner->email, true)
        ->assertRedirect(route('two-factor.challenge'))
        ->assertCookieMissing(Auth::guard('web')->getRecallerName());

    submitTwoFactorCode(totpCode($learner->two_factor_secret))
        ->assertRedirect(route('home'))
        ->assertCookie(Auth::guard('web')->getRecallerName());

    $this->assertAuthenticatedAs($learner);
    expect(session('two_factor'))->toBeNull();

    expect($learner->refresh()->two_factor_last_used_at)
        ->toBe(intdiv(now()->getTimestamp(), 30));
});

it('returns to the internal page the learner originally asked for', function (): void {
    $this->freezeTime();

    $learner = User::factory()->withTwoFactor()->create([
        'password' => 'secret-password',
    ]);

    asGuest();

    $this->get(route('sessions.index'))->assertRedirect(route('login'));

    twoFactorSignIn($learner->email)
        ->assertRedirect(route('two-factor.challenge'));

    submitTwoFactorCode(totpCode($learner->two_factor_secret))
        ->assertRedirect(route('sessions.index'));

    $this->assertAuthenticatedAs($learner);
});

it('answers a wrong code generically and keeps the challenge open', function (): void {
    $this->freezeTime();

    $learner = User::factory()->withTwoFactor()->create([
        'password' => 'secret-password',
    ]);

    asGuest();

    twoFactorSignIn($learner->email)
        ->assertRedirect(route('two-factor.challenge'));

    $valid = totpCode($learner->two_factor_secret);
    $wrong = (((int) $valid[0] + 1) % 10).substr($valid, 1);

    submitTwoFactorCode($wrong)
        ->assertSessionHasErrors([
            'code' => 'That code did not match. Try again or use a recovery code.',
        ]);

    $this->assertGuest();

    expect(session('two_factor.user_id'))->toBe($learner->id);
});

it('accepts a recovery code once and removes it from the account', function (): void {
    $learner = User::factory()->withTwoFactor()->create([
        'password' => 'secret-password',
    ]);

    asGuest();

    twoFactorSignIn($learner->email)
        ->assertRedirect(route('two-factor.challenge'));

    submitTwoFactorCode('', 'aaaaa-aaaaa')
        ->assertRedirect(route('home'));

    $this->assertAuthenticatedAs($learner);

    expect($learner->refresh()->two_factor_recovery_codes)->toHaveCount(7);

    asGuest();

    twoFactorSignIn($learner->email)
        ->assertRedirect(route('two-factor.challenge'));

    submitTwoFactorCode('', 'AAAAA-AAAAA')
        ->assertSessionHasErrors('code');

    $this->assertGuest();
});

it('refuses a replayed authenticator code', function (): void {
    $this->freezeTime();

    $learner = User::factory()->withTwoFactor()->create([
        'password' => 'secret-password',
    ]);

    $code = totpCode($learner->two_factor_secret);

    asGuest();

    twoFactorSignIn($learner->email)
        ->assertRedirect(route('two-factor.challenge'));

    submitTwoFactorCode($code)->assertRedirect(route('home'));

    $this->assertAuthenticatedAs($learner);

    asGuest();

    twoFactorSignIn($learner->email)
        ->assertRedirect(route('two-factor.challenge'));

    submitTwoFactorCode($code)->assertSessionHasErrors('code');

    $this->assertGuest();
});

it('expires a pending challenge after ten minutes', function (): void {
    $this->freezeTime();

    $learner = User::factory()->withTwoFactor()->create([
        'password' => 'secret-password',
    ]);

    asGuest();

    twoFactorSignIn($learner->email)
        ->assertRedirect(route('two-factor.challenge'));

    $this->travel(11)->minutes();

    $this->get(route('two-factor.challenge'))
        ->assertRedirect(route('login'))
        ->assertSessionHas(
            'status',
            'Your sign-in attempt expired. Please sign in again.',
        );

    $this->assertGuest();
});

it('sends a learner back to sign in when no challenge is pending', function (): void {
    asGuest();

    $this->get(route('two-factor.challenge'))
        ->assertRedirect(route('login'))
        ->assertSessionHas(
            'status',
            'Your sign-in attempt expired. Please sign in again.',
        );

    $this->post(route('two-factor.challenge.store'), ['code' => '123456'])
        ->assertRedirect(route('login'))
        ->assertSessionHas(
            'status',
            'Your sign-in attempt expired. Please sign in again.',
        );

    $this->assertGuest();
});

it('sends an already signed-in learner home from the challenge', function (): void {
    $this->get(route('two-factor.challenge'))->assertRedirect(route('home'));
});

it('throttles repeated wrong codes', function (): void {
    $this->freezeTime();

    $learner = User::factory()->withTwoFactor()->create([
        'password' => 'secret-password',
    ]);

    asGuest();

    twoFactorSignIn($learner->email)
        ->assertRedirect(route('two-factor.challenge'));

    $valid = totpCode($learner->two_factor_secret);
    $wrong = (((int) $valid[0] + 1) % 10).substr($valid, 1);

    foreach (range(1, 5) as $attempt) {
        submitTwoFactorCode($wrong)->assertSessionHasErrors('code');
    }

    submitTwoFactorCode($valid)
        ->assertStatus(429)
        ->assertSessionHasErrors([
            'code' => 'Too many attempts. Try again in 60 seconds.',
        ]);

    $this->assertGuest();
});

it('still owes the second factor after a password reset', function (): void {
    $this->freezeTime();
    Notification::fake();

    $learner = User::factory()->withTwoFactor()->create([
        'password' => 'old-password',
    ]);

    $token = Password::broker()->createToken($learner);

    asGuest();

    $this->post(route('password.store'), [
        'token' => $token,
        'email' => $learner->email,
        'password' => 'new-password',
        'password_confirmation' => 'new-password',
    ])->assertRedirect(route('two-factor.challenge'));

    $this->assertGuest();

    expect(Hash::check('new-password', $learner->refresh()->password))->toBeTrue();

    submitTwoFactorCode(totpCode($learner->two_factor_secret))
        ->assertRedirect(route('home'));

    $this->assertAuthenticatedAs($learner);
});
