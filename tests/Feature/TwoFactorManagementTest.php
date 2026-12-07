<?php

declare(strict_types=1);

use App\Enums\SecurityEvent;
use App\Models\User;
use App\Notifications\SecurityNotice;
use Database\Factories\UserFactory;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;

it('reports the status on the Security screen without exposing secrets', function (): void {
    $learner = User::factory()->withTwoFactor()->create();

    $this->actingAs($learner);

    $response = $this->get(route('settings.security'))
        ->assertOk()
        ->assertInertia(fn (Assert $page): Assert => $page
            ->component('settings/Security')
            ->where('two_factor.enabled', true)
            ->where('two_factor.pending', false)
            ->where('two_factor.recovery_codes_remaining', 8)
            ->where('recovery_codes', null)
            ->missing('secret')
            ->missing('qr_code'));

    expect($response->getContent())
        ->not->toContain(UserFactory::TWO_FACTOR_SECRET)
        ->not->toContain('AAAAA-AAAAA');

    $serialised = $learner->toArray();

    expect($serialised)->not->toHaveKey('two_factor_secret')
        ->and($serialised)->not->toHaveKey('two_factor_recovery_codes');
});

it('turns two-factor off with the password and a current code', function (): void {
    $this->freezeTime();
    Notification::fake();

    $learner = User::factory()->withTwoFactor()->create([
        'password' => 'secret-password',
    ]);

    $this->actingAs($learner);

    $this->from(route('settings.security'))
        ->delete(route('settings.security.two-factor.destroy'), [
            'current_password' => 'secret-password',
            'code' => totpCode($learner->two_factor_secret),
        ])
        ->assertRedirect(route('settings.security'))
        ->assertSessionHas('status', 'Two-factor authentication is off.');

    $learner->refresh();

    expect($learner->two_factor_secret)->toBeNull()
        ->and($learner->two_factor_confirmed_at)->toBeNull()
        ->and($learner->two_factor_recovery_codes)->toBeNull()
        ->and($learner->two_factor_last_used_at)->toBeNull()
        ->and($learner->hasTwoFactorEnabled())->toBeFalse();

    Notification::assertSentTo(
        $learner,
        SecurityNotice::class,
        fn (SecurityNotice $notice): bool => $notice->event === SecurityEvent::TwoFactorDisabled,
    );
});

it('refuses to turn two-factor off without the password and a valid code', function (): void {
    $this->freezeTime();

    $learner = User::factory()->withTwoFactor()->create([
        'password' => 'secret-password',
    ]);

    $this->actingAs($learner);

    $valid = totpCode($learner->two_factor_secret);
    $wrong = (((int) $valid[0] + 1) % 10).substr($valid, 1);

    $this->from(route('settings.security'))
        ->delete(route('settings.security.two-factor.destroy'), [
            'current_password' => 'not-my-password',
            'code' => $valid,
        ])
        ->assertSessionHasErrors('current_password');

    $this->from(route('settings.security'))
        ->delete(route('settings.security.two-factor.destroy'), [
            'current_password' => 'secret-password',
            'code' => $wrong,
        ])
        ->assertSessionHasErrors('code');

    $this->from(route('settings.security'))
        ->delete(route('settings.security.two-factor.destroy'), [
            'current_password' => 'secret-password',
        ])
        ->assertSessionHasErrors('code');

    expect($learner->refresh()->hasTwoFactorEnabled())->toBeTrue();
});

it('turns two-factor off with a recovery code when the device is lost', function (): void {
    $learner = User::factory()->withTwoFactor()->create([
        'password' => 'secret-password',
    ]);

    $this->actingAs($learner);

    $this->from(route('settings.security'))
        ->delete(route('settings.security.two-factor.destroy'), [
            'current_password' => 'secret-password',
            'recovery_code' => 'BBBBB-BBBBB',
        ])
        ->assertRedirect(route('settings.security'))
        ->assertSessionHas('status', 'Two-factor authentication is off.');

    expect($learner->refresh()->hasTwoFactorEnabled())->toBeFalse();
});

it('answers turning two-factor off as missing when it is already off', function (): void {
    $learner = User::factory()->create(['password' => 'secret-password']);

    $this->actingAs($learner);

    $this->from(route('settings.security'))
        ->delete(route('settings.security.two-factor.destroy'), [
            'current_password' => 'secret-password',
        ])
        ->assertNotFound();
});

it('regenerates recovery codes with the password and retires the old set', function (): void {
    Notification::fake();

    $learner = User::factory()->withTwoFactor()->create([
        'password' => 'secret-password',
    ]);

    $oldHashes = $learner->two_factor_recovery_codes;

    $this->actingAs($learner);

    $this->from(route('settings.security'))
        ->post(route('settings.security.two-factor.recovery-codes'), [
            'current_password' => 'secret-password',
        ])
        ->assertRedirect(route('settings.security'))
        ->assertSessionHas('status', 'Your recovery codes have been replaced.');

    $newCodes = session('recovery_codes');
    $learner->refresh();

    expect($newCodes)->toBeArray()->toHaveCount(8)
        ->and($learner->two_factor_recovery_codes)->toHaveCount(8)
        ->and($learner->two_factor_recovery_codes)->not->toBe($oldHashes)
        ->and($learner->hasTwoFactorEnabled())->toBeTrue();

    Notification::assertSentTo(
        $learner,
        SecurityNotice::class,
        fn (SecurityNotice $notice): bool => $notice->event === SecurityEvent::TwoFactorRecoveryCodesRegenerated,
    );

    asGuest();

    $this->post(route('login.store'), [
        'email' => $learner->email,
        'password' => 'secret-password',
    ])->assertRedirect(route('two-factor.challenge'));

    $this->post(route('two-factor.challenge.store'), [
        'recovery_code' => 'AAAAA-AAAAA',
    ])->assertSessionHasErrors('code');

    $this->assertGuest();
});

it('refuses to regenerate recovery codes without the password', function (): void {
    $learner = User::factory()->withTwoFactor()->create([
        'password' => 'secret-password',
    ]);

    $oldHashes = $learner->two_factor_recovery_codes;

    $this->actingAs($learner);

    $this->from(route('settings.security'))
        ->post(route('settings.security.two-factor.recovery-codes'))
        ->assertSessionHasErrors('current_password');

    $this->from(route('settings.security'))
        ->post(route('settings.security.two-factor.recovery-codes'), [
            'current_password' => 'not-my-password',
        ])
        ->assertSessionHasErrors('current_password');

    expect($learner->refresh()->two_factor_recovery_codes)->toBe($oldHashes);
});

it('lets a social-only account regenerate codes with a current code', function (): void {
    $this->freezeTime();

    $learner = User::factory()->socialOnly()->withTwoFactor()->create();

    $this->actingAs($learner);

    $this->from(route('settings.security'))
        ->post(route('settings.security.two-factor.recovery-codes'))
        ->assertSessionHasErrors('code');

    $this->from(route('settings.security'))
        ->post(route('settings.security.two-factor.recovery-codes'), [
            'code' => totpCode($learner->two_factor_secret),
        ])
        ->assertRedirect(route('settings.security'))
        ->assertSessionHas('status', 'Your recovery codes have been replaced.');

    expect(session('recovery_codes'))->toBeArray()->toHaveCount(8)
        ->and($learner->refresh()->two_factor_recovery_codes)->toHaveCount(8);
});

it('answers regenerating recovery codes as missing when two-factor is off', function (): void {
    $learner = User::factory()->create(['password' => 'secret-password']);

    $this->actingAs($learner);

    $this->from(route('settings.security'))
        ->post(route('settings.security.two-factor.recovery-codes'), [
            'current_password' => 'secret-password',
        ])
        ->assertNotFound();
});
