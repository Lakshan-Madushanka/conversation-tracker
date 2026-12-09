<?php

declare(strict_types=1);

use App\Enums\SecurityEvent;
use App\Models\User;
use App\Notifications\SecurityNotice;
use App\Notifications\VerifyPendingEmail;
use App\Support\AuthThrottleKeys;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use Inertia\Testing\AssertableInertia as Assert;

it('shows the profile and the deletion rules the screen explains', function (): void {
    $learner = User::factory()->create([
        'name' => 'Aiko',
        'email' => 'aiko@example.com',
    ]);

    $this->actingAs($learner);

    $this->get(route('settings.account'))
        ->assertOk()
        ->assertInertia(fn (Assert $page): Assert => $page
            ->component('settings/Account')
            ->where('account.name', 'Aiko')
            ->where('account.email', 'aiko@example.com')
            ->where('account.pending_email', null)
            ->where('account.deletion_scheduled_for', null)
            ->where('deletion.grace_days', 7)
            ->where('deletion.confirmation_word', 'DELETE'));
});

it('saves a trimmed name without sending a notice', function (): void {
    Notification::fake();

    $learner = User::factory()->create(['name' => 'Before']);
    $this->actingAs($learner);

    $this->from(route('settings.account'))
        ->patch(route('settings.account.profile'), ['name' => '  Aiko Tanaka  '])
        ->assertRedirect(route('settings.account'))
        ->assertSessionHas('status', 'Your name has been updated.');

    expect($learner->refresh()->name)->toBe('Aiko Tanaka');

    Notification::assertNothingSent();
});

it('refuses an empty name', function (): void {
    $learner = User::factory()->create(['name' => 'Kept']);
    $this->actingAs($learner);

    $this->from(route('settings.account'))
        ->patch(route('settings.account.profile'), ['name' => '   '])
        ->assertSessionHasErrors('name');

    expect($learner->refresh()->name)->toBe('Kept');
});

it('asks for the current password before moving the email', function (): void {
    Notification::fake();

    $learner = User::factory()->create([
        'email' => 'old@example.com',
        'password' => 'secret-password',
    ]);
    $this->actingAs($learner);

    $this->from(route('settings.account'))
        ->patch(route('settings.account.email'), ['email' => 'new@example.com'])
        ->assertSessionHasErrors('password');

    $this->from(route('settings.account'))
        ->patch(route('settings.account.email'), [
            'email' => 'new@example.com',
            'password' => 'not-my-password',
        ])
        ->assertSessionHasErrors('password');

    expect($learner->refresh()->pending_email)->toBeNull();
    Notification::assertNothingSent();
});

it('starts a verified move while the current address stays active', function (): void {
    Notification::fake();

    $learner = User::factory()->create([
        'email' => 'old@example.com',
        'password' => 'secret-password',
    ]);
    $this->actingAs($learner);

    $this->from(route('settings.account'))
        ->patch(route('settings.account.email'), [
            'email' => '  New@Example.com ',
            'password' => 'secret-password',
        ])
        ->assertRedirect(route('settings.account'))
        ->assertSessionHas(
            'status',
            'We sent a confirmation link to new@example.com. Your current address stays until it is confirmed.',
        );

    $learner->refresh();

    expect($learner->email)->toBe('old@example.com')
        ->and($learner->email_verified_at)->not->toBeNull()
        ->and($learner->pending_email)->toBe('new@example.com');

    Notification::assertSentTo(
        $learner,
        SecurityNotice::class,
        fn (SecurityNotice $notice): bool => $notice->event === SecurityEvent::EmailChangeRequested
            && $notice->pendingEmail === 'new@example.com',
    );

    Notification::assertSentOnDemand(
        VerifyPendingEmail::class,
        function (VerifyPendingEmail $notice, array $channels, object $notifiable) use ($learner): bool {
            $mail = $notice->toMail($notifiable);

            return $notifiable->routes['mail'] === 'new@example.com'
                && $mail->subject === 'Confirm your new email address'
                && str_contains((string) $mail->actionUrl, '/settings/account/email/confirm/'.$learner->id);
        },
    );
});

it('refuses the current address and an address another account holds', function (): void {
    Notification::fake();

    $learner = User::factory()->create([
        'email' => 'mine@example.com',
        'password' => 'secret-password',
    ]);
    User::factory()->create(['email' => 'taken@example.com']);
    $reserved = User::factory()->create();
    $reserved->forceFill(['pending_email' => 'reserved@example.com'])->save();

    $this->actingAs($learner);

    // Each refusal counts against the shared resend budget; forget the attempts
    // so the test can walk all three paths in one minute.
    $forgetAttempts = fn (): mixed => clearLimiter(
        'verification-resend',
        AuthThrottleKeys::accountOrIp($learner, null),
    );

    $forgetAttempts();
    $this->from(route('settings.account'))
        ->patch(route('settings.account.email'), [
            'email' => 'MINE@example.com',
            'password' => 'secret-password',
        ])
        ->assertSessionHasErrors(['email' => 'This is already your email address.']);

    $forgetAttempts();
    $this->from(route('settings.account'))
        ->patch(route('settings.account.email'), [
            'email' => 'taken@example.com',
            'password' => 'secret-password',
        ])
        ->assertSessionHasErrors(['email' => 'That email address is already in use.']);

    $forgetAttempts();
    $this->from(route('settings.account'))
        ->patch(route('settings.account.email'), [
            'email' => 'reserved@example.com',
            'password' => 'secret-password',
        ])
        ->assertSessionHasErrors(['email' => 'That email address is already in use.']);

    expect($learner->refresh()->pending_email)->toBeNull();
    Notification::assertNothingSent();
});

it('completes the move from the signed link and burns the leaving address’s recovery link', function (): void {
    Notification::fake();

    $learner = User::factory()->create(['email' => 'old@example.com']);
    $learner->forceFill(['pending_email' => 'new@example.com'])->save();

    DB::table('password_reset_tokens')->insert([
        'email' => 'old@example.com',
        'token' => 'a-reset-token',
        'created_at' => now(),
    ]);

    $this->actingAs($learner);

    $url = URL::temporarySignedRoute('settings.account.email.confirm', now()->addMinutes(60), [
        'id' => $learner->id,
        'hash' => sha1('new@example.com'),
    ]);

    $this->get($url)
        ->assertRedirect(route('settings.account'))
        ->assertSessionHas('status', 'Your email address has been updated.');

    $learner->refresh();

    expect($learner->email)->toBe('new@example.com')
        ->and($learner->pending_email)->toBeNull()
        ->and($learner->email_verified_at)->not->toBeNull()
        ->and(DB::table('password_reset_tokens')->where('email', 'old@example.com')->exists())->toBeFalse();

    Notification::assertSentOnDemand(
        SecurityNotice::class,
        function (SecurityNotice $notice, array $channels, object $notifiable) use ($learner): bool {
            $mail = $notice->toMail($notifiable);

            return $notifiable->routes['mail'] === 'old@example.com'
                && $notice->event === SecurityEvent::EmailChanged
                && $mail->greeting === 'Hello '.$learner->name.',';
        },
    );
});

it('refuses an unsigned, expired, foreign or mismatched confirmation link', function (): void {
    $learner = User::factory()->create(['email' => 'old@example.com']);
    $stranger = User::factory()->create();
    $learner->forceFill(['pending_email' => 'new@example.com'])->save();

    $this->actingAs($learner);

    $this->get(route('settings.account.email.confirm', [
        'id' => $learner->id,
        'hash' => sha1('new@example.com'),
    ]))->assertForbidden();

    $this->get(URL::temporarySignedRoute(
        'settings.account.email.confirm',
        now()->subMinute(),
        ['id' => $learner->id, 'hash' => sha1('new@example.com')],
    ))->assertForbidden();

    $this->get(URL::temporarySignedRoute(
        'settings.account.email.confirm',
        now()->addMinutes(60),
        ['id' => $stranger->id, 'hash' => sha1('new@example.com')],
    ))->assertForbidden();

    $this->get(URL::temporarySignedRoute(
        'settings.account.email.confirm',
        now()->addMinutes(60),
        ['id' => $learner->id, 'hash' => sha1('someone@example.com')],
    ))->assertForbidden();

    $learner->refresh();

    expect($learner->email)->toBe('old@example.com')
        ->and($learner->pending_email)->toBe('new@example.com');
});

it('drops the move calmly when another account took the address first', function (): void {
    Notification::fake();

    $learner = User::factory()->create(['email' => 'old@example.com']);
    $learner->forceFill(['pending_email' => 'new@example.com'])->save();
    User::factory()->create(['email' => 'new@example.com']);

    $this->actingAs($learner);

    $url = URL::temporarySignedRoute('settings.account.email.confirm', now()->addMinutes(60), [
        'id' => $learner->id,
        'hash' => sha1('new@example.com'),
    ]);

    $this->get($url)
        ->assertRedirect(route('settings.account'))
        ->assertSessionHasErrors([
            'email' => 'That email address is no longer available. Choose another.',
        ]);

    $learner->refresh();

    expect($learner->email)->toBe('old@example.com')
        ->and($learner->pending_email)->toBeNull();

    Notification::assertNothingSent();
});
