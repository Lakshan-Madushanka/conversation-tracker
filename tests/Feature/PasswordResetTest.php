<?php

declare(strict_types=1);

use App\Enums\SecurityEvent;
use App\Models\User;
use App\Notifications\SecurityNotice;
use Illuminate\Auth\Notifications\ResetPassword as ResetPasswordNotification;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Inertia\Testing\AssertableInertia as Assert;

it('answers a known and an unknown address the same way', function (): void {
    Notification::fake();

    $known = User::factory()->create();
    asGuest();

    $this->post(route('password.email'), ['email' => $known->email])
        ->assertRedirect();
    $status = session('status');

    $this->post(route('password.email'), ['email' => 'nobody@example.com'])
        ->assertRedirect();

    expect($status)
        ->toBe('If that email is registered, a reset link is on its way.')
        ->toBe(session('status'));

    Notification::assertSentTo($known, ResetPasswordNotification::class);
    Notification::assertCount(1);
});

it('resets the password, revokes other devices and rotates the remember token', function (): void {
    Notification::fake();

    $learner = User::factory()->create([
        'password' => 'old-password',
    ]);
    $rememberBefore = $learner->remember_token;

    DB::table('sessions')->insert([
        'id' => 'other-device',
        'user_id' => $learner->id,
        'ip_address' => '127.0.0.1',
        'user_agent' => 'test',
        'payload' => '',
        'last_activity' => now()->getTimestamp(),
    ]);

    $token = Password::broker()->createToken($learner);

    asGuest();
    $this->post(route('password.store'), [
        'token' => $token,
        'email' => $learner->email,
        'password' => 'new-password',
        'password_confirmation' => 'new-password',
    ])->assertRedirect(route('home'));

    $learner->refresh();

    expect(Hash::check('new-password', $learner->password))->toBeTrue()
        ->and($learner->remember_token)->not->toBe($rememberBefore)
        ->and(DB::table('sessions')->where('user_id', $learner->id)->exists())->toBeFalse();

    $this->assertAuthenticatedAs($learner);

    Notification::assertSentTo(
        $learner,
        SecurityNotice::class,
        fn (SecurityNotice $notice): bool => $notice->event === SecurityEvent::PasswordReset,
    );

    asGuest();
    $this->post(route('login.store'), [
        'email' => $learner->email,
        'password' => 'old-password',
    ])->assertSessionHasErrors('email');

    $this->post(route('login.store'), [
        'email' => $learner->email,
        'password' => 'new-password',
    ])->assertRedirect(route('home'));
});

it('lands an admin on the overview after resetting their password', function (): void {
    Notification::fake();

    $admin = User::factory()->admin()->create([
        'password' => 'old-password',
    ]);

    $token = Password::broker()->createToken($admin);

    asGuest();
    $this->post(route('password.store'), [
        'token' => $token,
        'email' => $admin->email,
        'password' => 'new-password',
        'password_confirmation' => 'new-password',
    ])
        ->assertRedirect(route('admin.dashboard'))
        ->assertSessionHas('status', 'Your password has been reset.');

    $this->assertAuthenticatedAs($admin);
});

it('refuses a reset link that has already been used', function (): void {
    $learner = User::factory()->create();
    $token = Password::broker()->createToken($learner);

    asGuest();
    $this->post(route('password.store'), [
        'token' => $token,
        'email' => $learner->email,
        'password' => 'new-password',
        'password_confirmation' => 'new-password',
    ])->assertRedirect(route('home'));

    asGuest();
    $this->post(route('password.store'), [
        'token' => $token,
        'email' => $learner->email,
        'password' => 'another-password',
        'password_confirmation' => 'another-password',
    ])->assertSessionHasErrors('email');

    expect(Hash::check('new-password', $learner->refresh()->password))->toBeTrue();
});

it('refuses an expired reset link', function (): void {
    $learner = User::factory()->create([
        'password' => 'old-password',
    ]);
    $token = 'expired-token';

    DB::table('password_reset_tokens')->insert([
        'email' => $learner->email,
        'token' => Hash::make($token),
        'created_at' => now()->subMinutes(61),
    ]);

    asGuest();
    $this->post(route('password.store'), [
        'token' => $token,
        'email' => $learner->email,
        'password' => 'new-password',
        'password_confirmation' => 'new-password',
    ])->assertSessionHasErrors('email');

    expect(Hash::check('old-password', $learner->refresh()->password))->toBeTrue();
});

it('shows the reset form from a valid link', function (): void {
    $learner = User::factory()->create();
    $token = Password::broker()->createToken($learner);

    asGuest();

    $this->get(route('password.reset', [
        'token' => $token,
        'email' => $learner->email,
    ]))
        ->assertOk()
        ->assertInertia(fn (Assert $page): Assert => $page
            ->component('auth/ResetPassword')
            ->where('token', $token)
            ->where('email', $learner->email));
});
