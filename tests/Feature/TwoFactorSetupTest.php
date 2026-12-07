<?php

declare(strict_types=1);

use App\Enums\SecurityEvent;
use App\Models\User;
use App\Notifications\SecurityNotice;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;

it('starts setup with the current password and stores an encrypted secret', function (): void {
    $learner = User::factory()->create(['password' => 'secret-password']);
    $this->actingAs($learner);

    $this->from(route('settings.security'))
        ->post(route('settings.security.two-factor.setup.store'), [
            'current_password' => 'secret-password',
        ])
        ->assertRedirect(route('settings.security.two-factor.setup'))
        ->assertSessionHas('status');

    $learner->refresh();

    expect($learner->hasPendingTwoFactorSetup())->toBeTrue()
        ->and($learner->hasTwoFactorEnabled())->toBeFalse()
        ->and($learner->two_factor_secret)->not->toBeNull()
        ->and($learner->two_factor_confirmed_at)->toBeNull();

    $stored = DB::table('users')->where('id', $learner->id)->value('two_factor_secret');

    expect($stored)->toBeString()
        ->and($stored)->not->toBe($learner->two_factor_secret);
});

it('refuses to start setup without the current password', function (): void {
    $learner = User::factory()->create(['password' => 'secret-password']);
    $this->actingAs($learner);

    $this->from(route('settings.security'))
        ->post(route('settings.security.two-factor.setup.store'))
        ->assertSessionHasErrors('current_password');

    $this->from(route('settings.security'))
        ->post(route('settings.security.two-factor.setup.store'), [
            'current_password' => 'not-my-password',
        ])
        ->assertSessionHasErrors('current_password');

    expect($learner->refresh()->two_factor_secret)->toBeNull();
});

it('shows the QR code and grouped secret only while setup is pending', function (): void {
    $learner = User::factory()->create(['password' => 'secret-password']);
    $this->actingAs($learner);

    $this->post(route('settings.security.two-factor.setup.store'), [
        'current_password' => 'secret-password',
    ]);

    $secret = $learner->refresh()->two_factor_secret;

    $response = $this->get(route('settings.security.two-factor.setup'))
        ->assertOk()
        ->assertInertia(fn (Assert $page): Assert => $page
            ->component('settings/TwoFactorSetup')
            ->where('two_factor.enabled', false)
            ->where('two_factor.pending', true)
            ->where('secret', implode(' ', str_split($secret, 4)))
            ->where('qr_code', fn (mixed $value): bool => is_string($value)
                && str_starts_with($value, 'data:image/svg+xml;base64,')));

    expect($response->getContent())->not->toContain($secret);
});

it('enables two-factor, issues one-time codes and ends every other session', function (): void {
    $this->freezeTime();
    Notification::fake();

    $learner = User::factory()->create(['password' => 'secret-password']);
    $this->actingAs($learner);

    $this->post(route('settings.security.two-factor.setup.store'), [
        'current_password' => 'secret-password',
    ]);

    $secret = $learner->refresh()->two_factor_secret;

    DB::table('sessions')->insert([
        'id' => 'other-device',
        'user_id' => $learner->id,
        'ip_address' => '203.0.113.5',
        'user_agent' => 'test',
        'payload' => '',
        'last_activity' => now()->getTimestamp(),
    ]);

    $this->post(route('settings.security.two-factor.confirm'), [
        'code' => totpCode($secret),
    ])
        ->assertRedirect(route('settings.security'))
        ->assertSessionHas('status', 'Two-factor authentication is on.');

    $codes = session('recovery_codes');
    $learner->refresh();

    expect($codes)->toBeArray()->toHaveCount(8)
        ->and($learner->hasTwoFactorEnabled())->toBeTrue()
        ->and($learner->two_factor_recovery_codes)->toHaveCount(8)
        ->and($learner->two_factor_last_used_at)->toBe(intdiv(now()->getTimestamp(), 30))
        ->and(DB::table('sessions')->where('id', 'other-device')->exists())->toBeFalse();

    foreach ($codes as $plain) {
        expect($learner->two_factor_recovery_codes)
            ->not->toContain($plain)
            ->not->toContain($secret);
    }

    Notification::assertSentTo(
        $learner,
        SecurityNotice::class,
        fn (SecurityNotice $notice): bool => $notice->event === SecurityEvent::TwoFactorEnabled,
    );

    $this->get(route('settings.security'))
        ->assertInertia(fn (Assert $page): Assert => $page
            ->component('settings/Security')
            ->where('two_factor.enabled', true)
            ->where('two_factor.pending', false)
            ->where('two_factor.recovery_codes_remaining', 8)
            ->where('recovery_codes', $codes)
            ->missing('secret')
            ->missing('qr_code'));

    // The plaintext list is flashed exactly once.
    $this->get(route('settings.security'))
        ->assertInertia(fn (Assert $page): Assert => $page
            ->where('recovery_codes', null));
});

it('keeps setup pending when the confirmation code is wrong', function (): void {
    $this->freezeTime();

    $learner = User::factory()->create(['password' => 'secret-password']);
    $this->actingAs($learner);

    $this->post(route('settings.security.two-factor.setup.store'), [
        'current_password' => 'secret-password',
    ]);

    $secret = $learner->refresh()->two_factor_secret;
    $valid = totpCode($secret);
    $wrong = (((int) $valid[0] + 1) % 10).substr($valid, 1);

    $this->post(route('settings.security.two-factor.confirm'), [
        'code' => $wrong,
    ])->assertSessionHasErrors('code');

    expect($learner->refresh()->hasPendingTwoFactorSetup())->toBeTrue()
        ->and($learner->two_factor_confirmed_at)->toBeNull();
});

it('cancels a pending setup and clears the secret', function (): void {
    $learner = User::factory()->create(['password' => 'secret-password']);
    $this->actingAs($learner);

    $this->post(route('settings.security.two-factor.setup.store'), [
        'current_password' => 'secret-password',
    ]);

    $this->delete(route('settings.security.two-factor.setup.cancel'))
        ->assertRedirect(route('settings.security'))
        ->assertSessionHas('status', 'Two-factor setup was cancelled.');

    $learner->refresh();

    expect($learner->two_factor_secret)->toBeNull()
        ->and($learner->hasPendingTwoFactorSetup())->toBeFalse()
        ->and($learner->hasTwoFactorEnabled())->toBeFalse();
});

it('lets a social-only account start setup without a password', function (): void {
    $learner = User::factory()->socialOnly()->create();
    $this->actingAs($learner);

    $this->post(route('settings.security.two-factor.setup.store'))
        ->assertRedirect(route('settings.security.two-factor.setup'));

    expect($learner->refresh()->hasPendingTwoFactorSetup())->toBeTrue();
});

it('refuses setup screens and writes once two-factor is already on', function (): void {
    $learner = User::factory()->withTwoFactor()->create([
        'password' => 'secret-password',
    ]);
    $this->actingAs($learner);

    $this->post(route('settings.security.two-factor.setup.store'), [
        'current_password' => 'secret-password',
    ])->assertNotFound();

    $this->delete(route('settings.security.two-factor.setup.cancel'))
        ->assertNotFound();

    $this->get(route('settings.security.two-factor.setup'))
        ->assertRedirect(route('settings.security'))
        ->assertSessionHas('status', 'Two-factor authentication is already on.');
});

it('answers confirm and cancel as missing without a pending setup', function (): void {
    $learner = User::factory()->create();
    $this->actingAs($learner);

    $this->post(route('settings.security.two-factor.confirm'), [
        'code' => '123456',
    ])->assertNotFound();

    $this->delete(route('settings.security.two-factor.setup.cancel'))
        ->assertNotFound();
});

it('never serialises the secret or recovery hashes on the model', function (): void {
    $learner = User::factory()->withTwoFactor()->create();

    $serialised = $learner->toArray();

    expect($serialised)->not->toHaveKey('two_factor_secret')
        ->and($serialised)->not->toHaveKey('two_factor_recovery_codes')
        ->and(json_encode($learner))->not->toContain($learner->two_factor_secret);
});
