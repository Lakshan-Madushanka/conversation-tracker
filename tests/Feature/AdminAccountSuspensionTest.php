<?php

declare(strict_types=1);

use App\Enums\SecurityEvent;
use App\Models\KnownDevice;
use App\Models\User;
use App\Notifications\SecurityNotice;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\User as SocialiteUser;

function suspendedGoogleUser(string $id, string $email): SocialiteUser
{
    return SocialiteUser::fake([
        'id' => $id,
        'name' => 'Google Learner',
        'email' => $email,
        'email_verified' => true,
    ]);
}

it('suspends an account with typed confirmation, revokes access, and signs the target out', function (): void {
    Notification::fake();

    $admin = User::factory()->admin()->create();
    $target = User::factory()->create([
        'email' => 'target@example.com',
        'remember_token' => 'old-remember-token',
    ]);

    DB::table('sessions')->insert([
        'id' => Str::random(40),
        'user_id' => $target->id,
        'ip_address' => '127.0.0.1',
        'user_agent' => 'test',
        'payload' => 'payload',
        'last_activity' => now()->timestamp,
    ]);

    KnownDevice::query()->create([
        'user_id' => $target->id,
        'token_hash' => hash('sha256', 'device-token'),
        'last_seen_at' => now(),
    ]);

    $this->actingAs($admin)
        ->from(route('admin.accounts.index'))
        ->post(route('admin.accounts.suspend', $target), [
            'confirm' => 'target@example.com',
        ])
        ->assertRedirect(route('admin.accounts.index'))
        ->assertSessionHas('status', 'Account suspended.');

    $target->refresh();

    expect($target->suspended_at)->not->toBeNull();
    expect($target->remember_token)->not->toBe('old-remember-token');
    expect(DB::table('sessions')->where('user_id', $target->id)->count())->toBe(0);
    expect($target->knownDevices()->count())->toBe(0);

    Notification::assertSentToTimes($target, SecurityNotice::class, 1);
    Notification::assertSentTo($target, SecurityNotice::class, fn (SecurityNotice $notice): bool => $notice->event === SecurityEvent::AccountSuspended);
});

it('requires the target email confirmation to suspend an account', function (): void {
    $admin = User::factory()->admin()->create();
    $target = User::factory()->create(['email' => 'target@example.com']);

    $this->actingAs($admin)
        ->post(route('admin.accounts.suspend', $target), [
            'confirm' => 'wrong@example.com',
        ])
        ->assertSessionHasErrors('confirm');

    expect($target->fresh()->suspended_at)->toBeNull();
});

it('refuses a suspended account with the password only after the correct password', function (): void {
    $target = User::factory()->create([
        'email' => 'suspended@example.com',
        'password' => 'secret-password',
    ]);
    $target->forceFill(['suspended_at' => now()])->save();

    asGuest();

    $this->post(route('login.store'), [
        'email' => 'suspended@example.com',
        'password' => 'wrong-password',
    ])->assertSessionHasErrors([
        'email' => 'These credentials do not match our records.',
    ]);

    $this->post(route('login.store'), [
        'email' => 'suspended@example.com',
        'password' => 'secret-password',
    ])->assertSessionHasErrors([
        'email' => 'This account is not active. Contact support.',
    ]);

    $this->assertGuest();
});

it('refuses a suspended account with a google callback after the provider identifies them', function (): void {
    $target = User::factory()->create([
        'email' => 'google-suspended@example.com',
    ]);
    $target->forceFill(['suspended_at' => now()])->save();

    $target->socialAccounts()->create([
        'provider' => 'google',
        'provider_user_id' => 'google-user-1',
        'email' => $target->email,
    ]);

    asGuest();

    config([
        'services.social.providers' => ['google'],
        'services.google.client_id' => 'test-client-id',
        'services.google.client_secret' => 'test-client-secret',
    ]);

    Socialite::fake('google', suspendedGoogleUser('google-user-1', 'google-suspended@example.com'));

    $this->get(route('social.redirect', ['provider' => 'google']))->assertRedirect();

    $this->get(route('social.callback', ['provider' => 'google']))
        ->assertRedirect(route('login'))
        ->assertSessionHas('status', 'This account is not active. Contact support.');

    $this->assertGuest();
});

it('refuses a suspended account with a previously valid remember cookie', function (): void {
    $target = User::factory()->create([
        'email' => 'remember-suspended@example.com',
        'password' => 'secret-password',
    ]);

    asGuest();

    $login = $this->post(route('login.store'), [
        'email' => 'remember-suspended@example.com',
        'password' => 'secret-password',
        'remember' => true,
    ])->assertRedirect(route('home'));

    $recaller = Auth::guard('web')->getRecallerName();
    $cookie = collect($login->headers->getCookies())->first(fn ($cookie): bool => $cookie->getName() === $recaller);
    expect($cookie)->not->toBeNull();

    $admin = User::factory()->admin()->create();
    $this->actingAs($admin)
        ->post(route('admin.accounts.suspend', $target), [
            'confirm' => 'remember-suspended@example.com',
        ])->assertRedirect();

    $this->app['auth']->forgetGuards();
    $this->flushSession();
    $this->assertGuest();

    $this->call('GET', route('sessions.index'), [], [$recaller => $cookie->getValue()])
        ->assertRedirect(route('login'));

    $this->assertGuest();
});

it('sends one notice for suspension and one for reinstatement but none for a failed sign-in attempt', function (): void {
    Notification::fake();

    $admin = User::factory()->admin()->create();
    $target = User::factory()->create([
        'email' => 'notify@example.com',
        'password' => 'secret-password',
    ]);

    $this->actingAs($admin)
        ->post(route('admin.accounts.suspend', $target), [
            'confirm' => 'notify@example.com',
        ])->assertRedirect();

    $this->actingAs($admin)
        ->post(route('admin.accounts.reinstate', $target->fresh()))
        ->assertRedirect();

    Notification::assertSentToTimes($target, SecurityNotice::class, 2);
    Notification::assertSentTo($target, SecurityNotice::class, fn (SecurityNotice $notice): bool => $notice->event === SecurityEvent::AccountSuspended);
    Notification::assertSentTo($target, SecurityNotice::class, fn (SecurityNotice $notice): bool => $notice->event === SecurityEvent::AccountReinstated);

    $target->fresh()->forceFill(['suspended_at' => now()])->save();
    Notification::fake();

    asGuest();
    $this->post(route('login.store'), [
        'email' => 'notify@example.com',
        'password' => 'secret-password',
    ])->assertSessionHasErrors('email');

    Notification::assertNothingSent();
});

it('reinstates a suspended account and restores sign-in exactly as before', function (): void {
    $target = User::factory()->withTwoFactor()->create([
        'email' => 'reinstate@example.com',
        'password' => 'secret-password',
    ]);
    $target->socialAccounts()->create([
        'provider' => 'google',
        'provider_user_id' => 'google-user-2',
        'email' => $target->email,
    ]);

    $passwordHash = $target->password;
    $secret = $target->two_factor_secret;
    $codes = $target->two_factor_recovery_codes;
    $confirmedAt = $target->two_factor_confirmed_at;
    $providerId = $target->socialAccounts()->sole()->provider_user_id;

    $target->forceFill(['suspended_at' => now()])->save();

    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)
        ->post(route('admin.accounts.reinstate', $target))
        ->assertRedirect()
        ->assertSessionHas('status', 'Account reinstated.');

    $target->refresh();

    expect($target->suspended_at)->toBeNull();
    expect($target->password)->toBe($passwordHash);
    expect(Hash::check('secret-password', (string) $target->password))->toBeTrue();
    expect($target->two_factor_secret)->toBe($secret);
    expect($target->two_factor_recovery_codes)->toBe($codes);
    expect($target->two_factor_confirmed_at?->timestamp)->toBe($confirmedAt?->timestamp);
    expect($target->socialAccounts()->sole()->provider_user_id)->toBe($providerId);

    asGuest();
    $this->post(route('login.store'), [
        'email' => 'reinstate@example.com',
        'password' => 'secret-password',
    ])->assertRedirect(route('two-factor.challenge'));

    $this->assertGuest();
});

it('refuses suspending the acting admin, a pending deletion account, and an already suspended account', function (): void {
    $admin = User::factory()->admin()->create([
        'email' => 'admin-self@example.com',
    ]);
    $pendingDeletion = User::factory()->create(['email' => 'pending@example.com']);
    $pendingDeletion->forceFill(['deletion_requested_at' => now()])->save();
    $suspended = User::factory()->create(['email' => 'already@example.com']);
    $suspended->forceFill(['suspended_at' => now()])->save();

    $this->actingAs($admin);

    $this->post(route('admin.accounts.suspend', $admin), ['confirm' => $admin->email])
        ->assertSessionHasErrors('confirm');
    expect($admin->fresh()->suspended_at)->toBeNull();

    $this->post(route('admin.accounts.suspend', $pendingDeletion), ['confirm' => $pendingDeletion->email])
        ->assertSessionHasErrors('confirm');
    expect($pendingDeletion->fresh()->suspended_at)->toBeNull();

    $this->post(route('admin.accounts.suspend', $suspended), ['confirm' => $suspended->email])
        ->assertSessionHasErrors('confirm');
});

it('refuses suspending the last active admin', function (): void {
    $acting = User::factory()->admin()->create(['email' => 'acting@example.com']);
    $lastActive = User::factory()->admin()->create(['email' => 'last@example.com']);
    User::factory()->admin()->suspended()->create();
    User::factory()->admin()->pendingDeletion()->create();

    // Two active admins exist: suspending one is allowed.
    $this->actingAs($acting)
        ->post(route('admin.accounts.suspend', $lastActive), ['confirm' => $lastActive->email])
        ->assertRedirect();
    expect($lastActive->fresh()->suspended_at)->not->toBeNull();

    // Now acting is the only active admin and cannot suspend themselves.
    $this->actingAs($acting)
        ->post(route('admin.accounts.suspend', $acting), ['confirm' => $acting->email])
        ->assertSessionHasErrors('confirm');
    expect($acting->fresh()->suspended_at)->toBeNull();
});

it('does not change the purge date when suspension is refused for a pending deletion account and a suspended account still completes the window', function (): void {
    $admin = User::factory()->admin()->create();
    $pendingDeletion = User::factory()->create([
        'email' => 'pending@example.com',
        'deletion_requested_at' => now()->subDays(2),
    ]);

    $this->actingAs($admin)
        ->post(route('admin.accounts.suspend', $pendingDeletion), ['confirm' => $pendingDeletion->email])
        ->assertSessionHasErrors('confirm');

    expect($pendingDeletion->fresh()->deletion_requested_at?->timestamp)
        ->toBe($pendingDeletion->deletion_requested_at?->timestamp);

    $suspended = User::factory()->create([
        'email' => 'suspended-pending@example.com',
        'deletion_requested_at' => now()->subDays(8),
    ]);
    $suspended->forceFill(['suspended_at' => now()])->save();

    $this->artisan('accounts:purge')
        ->assertExitCode(0);

    expect(User::query()->whereKey($suspended->id)->exists())->toBeFalse();
});

it('reinstates an account inside its deletion window and keeps the two-factor gate before restore completes', function (): void {
    Notification::fake();

    $admin = User::factory()->admin()->create();
    $target = User::factory()->withTwoFactor()->create([
        'email' => 'restore-window@example.com',
        'deletion_requested_at' => now()->subDay(),
    ]);

    $secret = $target->two_factor_secret;
    $codes = $target->two_factor_recovery_codes;

    $this->actingAs($admin)
        ->post(route('admin.accounts.reinstate', $target))
        ->assertRedirect()
        ->assertSessionHas('status', 'Account reinstated.');

    $target->refresh();

    expect($target->deletion_requested_at)->toBeNull();
    expect($target->two_factor_secret)->toBe($secret);
    expect($target->two_factor_recovery_codes)->toBe($codes);

    Notification::assertSentTo($target, SecurityNotice::class, fn (SecurityNotice $notice): bool => $notice->event === SecurityEvent::AccountRestored);

    asGuest();
    $this->post(route('login.store'), [
        'email' => 'restore-window@example.com',
        'password' => 'password',
    ])->assertRedirect(route('two-factor.challenge'));

    $this->assertGuest();
});

it('refuses a learner or guest from admin suspension routes', function (): void {
    $target = User::factory()->create();

    $this->post(route('admin.accounts.suspend', $target), ['confirm' => $target->email])
        ->assertForbidden();

    asGuest();
    $this->post(route('admin.accounts.suspend', $target), ['confirm' => $target->email])
        ->assertRedirect(route('login'));
});
