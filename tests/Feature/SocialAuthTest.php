<?php

declare(strict_types=1);

use App\Enums\SecurityEvent;
use App\Models\SocialAccount;
use App\Models\User;
use App\Notifications\SecurityNotice;
use App\Support\KnownDeviceCookie;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Support\Facades\Notification;
use Laravel\Socialite\Contracts\Provider;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\InvalidStateException;
use Laravel\Socialite\Two\User as SocialiteUser;
use Mockery\MockInterface;

/**
 * A provider user carrying the raw fields Google reports.
 *
 * @param  array<string, mixed>  $overrides
 */
function fakeGoogleUser(array $overrides = []): SocialiteUser
{
    return SocialiteUser::fake(array_merge([
        'id' => 'google-123',
        'nickname' => 'aiko',
        'name' => 'Aiko Tanaka',
        'email' => 'aiko@example.com',
        'email_verified' => true,
    ], $overrides));
}

/**
 * @param  array<string, mixed>|null  $user
 */
function mockGoogleProvider(?SocialiteUser $user = null): MockInterface
{
    $provider = Mockery::mock(Provider::class);

    $provider->shouldReceive('redirect')
        ->andReturn(redirect('https://accounts.google.com/o/oauth2/auth'));

    if ($user instanceof SocialiteUser) {
        $provider->shouldReceive('user')->andReturn($user);
    }

    Socialite::shouldReceive('driver')
        ->with('google')
        ->andReturn($provider);

    return $provider;
}

/**
 * @return array<string, string>
 */
function socialIntent(string $intent = 'login'): array
{
    return [
        'social.intent' => $intent,
        'social.provider' => 'google',
    ];
}

beforeEach(function (): void {
    config([
        'services.social.providers' => ['google'],
        'services.google.client_id' => 'test-client-id',
        'services.google.client_secret' => 'test-client-secret',
    ]);
});

it('starts a Google redirect and remembers the guest sign-in intent', function (): void {
    mockGoogleProvider();
    asGuest();

    $this->get(route('social.redirect', ['provider' => 'google']))
        ->assertRedirect('https://accounts.google.com/o/oauth2/auth')
        ->assertSessionHas([
            'social.intent' => 'login',
            'social.provider' => 'google',
        ]);
});

it('stays in the app when a listed provider has no credentials', function (): void {
    config([
        'services.google.client_id' => null,
        'services.google.client_secret' => null,
    ]);
    asGuest();

    $this->get(route('social.redirect', ['provider' => 'google']))
        ->assertRedirect(route('login'))
        ->assertSessionHas(
            'status',
            'Google sign-in is not available right now. Use your email and password instead.',
        )
        ->assertSessionMissing('social.intent');
});

it('answers an unlisted provider as missing', function (): void {
    asGuest();

    $this->get(route('social.redirect', ['provider' => 'github']))
        ->assertNotFound();

    $this->withSession([
        'social.intent' => 'login',
        'social.provider' => 'github',
    ])->get(route('social.callback', ['provider' => 'github']))
        ->assertNotFound();
});

it('creates a passwordless verified account from a verified Google email', function (): void {
    Notification::fake();
    mockGoogleProvider(fakeGoogleUser());
    asGuest();

    $response = $this->withSession(socialIntent())
        ->get(route('social.callback', ['provider' => 'google']));

    $response->assertRedirect(route('home'))
        ->assertCookie(KnownDeviceCookie::NAME);

    $learner = User::query()->where('email', 'aiko@example.com')->sole();

    expect($learner->name)->toBe('Aiko Tanaka')
        ->and($learner->password)->toBeNull()
        ->and($learner->hasPassword())->toBeFalse()
        ->and($learner->hasVerifiedEmail())->toBeTrue();

    $this->assertAuthenticatedAs($learner);

    $this->assertDatabaseHas('social_accounts', [
        'user_id' => $learner->id,
        'provider' => 'google',
        'provider_user_id' => 'google-123',
        'email' => 'aiko@example.com',
    ]);

    Notification::assertNothingSent();
});

it('lands an admin on the overview after signing in with Google', function (): void {
    Notification::fake();

    $admin = User::factory()->admin()->create(['email' => 'aiko@example.com']);
    $admin->socialAccounts()->create([
        'provider' => 'google',
        'provider_user_id' => 'google-123',
        'email' => 'aiko@example.com',
    ]);

    mockGoogleProvider(fakeGoogleUser());
    asGuest();

    $this->withSession(socialIntent())
        ->get(route('social.callback', ['provider' => 'google']))
        ->assertRedirect(route('admin.dashboard'));

    $this->assertAuthenticatedAs($admin);
});

it('uses the email local part when Google shares no name', function (): void {
    mockGoogleProvider(fakeGoogleUser([
        'name' => null,
        'nickname' => null,
        'email' => 'local.part@example.com',
    ]));
    asGuest();

    $this->withSession(socialIntent())
        ->get(route('social.callback', ['provider' => 'google']))
        ->assertRedirect(route('home'));

    expect(User::query()->where('email', 'local.part@example.com')->sole()->name)
        ->toBe('local.part');
});

it('creates an unverified account when Google has not verified the email', function (): void {
    Notification::fake();
    mockGoogleProvider(fakeGoogleUser(['email_verified' => false]));
    asGuest();

    $this->withSession(socialIntent())
        ->get(route('social.callback', ['provider' => 'google']))
        ->assertRedirect(route('verification.notice'));

    $learner = User::query()->where('email', 'aiko@example.com')->sole();

    expect($learner->password)->toBeNull()
        ->and($learner->hasVerifiedEmail())->toBeFalse();

    $this->assertAuthenticatedAs($learner);

    Notification::assertSentTo($learner, VerifyEmail::class);
});

it('creates nothing when Google shares no email', function (): void {
    mockGoogleProvider(fakeGoogleUser(['email' => null]));
    asGuest();

    $this->withSession(socialIntent())
        ->get(route('social.callback', ['provider' => 'google']))
        ->assertRedirect(route('login'))
        ->assertSessionHas(
            'status',
            'Google did not share an email address. Create an account with your email instead.',
        );

    $this->assertGuest();
    expect(User::query()->where('email', 'aiko@example.com')->exists())->toBeFalse();
});

it('never links a guest Google identity to an existing account', function (): void {
    $existing = User::factory()->create(['email' => 'aiko@example.com']);
    mockGoogleProvider(fakeGoogleUser());
    asGuest();

    $this->withSession(socialIntent())
        ->get(route('social.callback', ['provider' => 'google']))
        ->assertRedirect(route('login'))
        ->assertSessionHas(
            'status',
            'An account already uses this email. Sign in with your password, then connect Google under Settings → Security.',
        );

    $this->assertGuest();

    expect(SocialAccount::query()->where('user_id', $existing->id)->exists())
        ->toBeFalse()
        ->and(User::query()->where('email', 'aiko@example.com')->count())->toBe(1);
});

it('signs in an already linked account and reports the new device', function (): void {
    Notification::fake();

    $learner = User::factory()->socialOnly()->create([
        'email' => 'aiko@example.com',
    ]);
    $learner->socialAccounts()->create([
        'provider' => 'google',
        'provider_user_id' => 'google-123',
        'email' => 'aiko@example.com',
    ]);

    mockGoogleProvider(fakeGoogleUser());
    asGuest();

    $this->withSession(socialIntent())
        ->get(route('social.callback', ['provider' => 'google']))
        ->assertRedirect(route('home'));

    $this->assertAuthenticatedAs($learner);

    Notification::assertSentTo(
        $learner,
        SecurityNotice::class,
        fn (SecurityNotice $notice): bool => $notice->event === SecurityEvent::NewDeviceSignIn,
    );
});

it('restores a linked account still inside its deletion window', function (): void {
    Notification::fake();

    $learner = User::factory()->socialOnly()->create([
        'email' => 'aiko@example.com',
    ]);
    $learner->forceFill(['deletion_requested_at' => now()->subDay()])->save();
    $learner->socialAccounts()->create([
        'provider' => 'google',
        'provider_user_id' => 'google-123',
        'email' => 'aiko@example.com',
    ]);

    mockGoogleProvider(fakeGoogleUser());
    asGuest();

    $this->withSession(socialIntent())
        ->get(route('social.callback', ['provider' => 'google']))
        ->assertRedirect(route('home'))
        ->assertSessionHas('status', 'Your account has been restored.');

    expect($learner->refresh()->deletion_requested_at)->toBeNull();
    $this->assertAuthenticatedAs($learner);
});

it('refuses a linked account whose deletion window has closed', function (): void {
    $learner = User::factory()->socialOnly()->create([
        'email' => 'aiko@example.com',
    ]);
    $learner->forceFill(['deletion_requested_at' => now()->subDays(8)])->save();
    $learner->socialAccounts()->create([
        'provider' => 'google',
        'provider_user_id' => 'google-123',
        'email' => 'aiko@example.com',
    ]);

    mockGoogleProvider(fakeGoogleUser());
    asGuest();

    $this->withSession(socialIntent())
        ->get(route('social.callback', ['provider' => 'google']))
        ->assertRedirect(route('login'))
        ->assertSessionHas(
            'status',
            'This account cannot be signed in right now. Try signing in with your password.',
        );

    $this->assertGuest();
});

it('fails calmly on denied consent and clears the intent', function (): void {
    asGuest();

    $this->withSession(socialIntent())
        ->get(route('social.callback', [
            'provider' => 'google',
            'error' => 'access_denied',
        ]))
        ->assertRedirect(route('login'))
        ->assertSessionHas(
            'status',
            'Google sign-in was cancelled. You can try again or use your password.',
        )
        ->assertSessionMissing(['social.intent', 'social.provider']);
});

it('fails calmly on an invalid state', function (): void {
    $provider = Mockery::mock(Provider::class);
    $provider->shouldReceive('user')->andThrow(new InvalidStateException);
    Socialite::shouldReceive('driver')->with('google')->andReturn($provider);

    asGuest();

    $this->withSession(socialIntent())
        ->get(route('social.callback', ['provider' => 'google']))
        ->assertRedirect(route('login'))
        ->assertSessionHas('status', 'That sign-in link expired. Please try again.');
});

it('fails calmly when the provider cannot answer', function (): void {
    $provider = Mockery::mock(Provider::class);
    $provider->shouldReceive('user')->andThrow(new RuntimeException('provider down'));
    Socialite::shouldReceive('driver')->with('google')->andReturn($provider);

    asGuest();

    $this->withSession(socialIntent())
        ->get(route('social.callback', ['provider' => 'google']))
        ->assertRedirect(route('login'))
        ->assertSessionHas(
            'status',
            'Google could not complete the sign-in. Please try again.',
        );
});

it('refuses a callback whose remembered provider does not match', function (): void {
    asGuest();

    $this->withSession([
        'social.intent' => 'login',
        'social.provider' => 'github',
    ])->get(route('social.callback', ['provider' => 'google']))
        ->assertRedirect(route('login'))
        ->assertSessionHas(
            'status',
            'That sign-in could not be completed. Please start again.',
        );
});

it('does not switch an already signed-in learner to another account', function (): void {
    $learner = User::factory()->create(['email' => 'current@example.com']);
    mockGoogleProvider(fakeGoogleUser());
    $this->actingAs($learner);

    $this->withSession(socialIntent())
        ->get(route('social.callback', ['provider' => 'google']))
        ->assertRedirect(route('home'))
        ->assertSessionHas('status', 'You are already signed in.');

    $this->assertAuthenticatedAs($learner);
    expect(User::query()->where('email', 'aiko@example.com')->exists())->toBeFalse();
});

it('throttles repeated provider redirects calmly', function (): void {
    mockGoogleProvider();
    asGuest();

    foreach (range(1, 10) as $attempt) {
        $this->get(route('social.redirect', ['provider' => 'google']))
            ->assertRedirect('https://accounts.google.com/o/oauth2/auth');
    }

    $this->get(route('social.redirect', ['provider' => 'google']))
        ->assertStatus(429)
        ->assertSessionHas(
            'status',
            'Too many attempts. Try again in 60 seconds.',
        );
});

it('holds a linked account at the second factor before signing it in', function (): void {
    Notification::fake();

    $learner = User::factory()->socialOnly()->withTwoFactor()->create([
        'email' => 'aiko@example.com',
    ]);
    $learner->socialAccounts()->create([
        'provider' => 'google',
        'provider_user_id' => 'google-123',
        'email' => 'aiko@example.com',
    ]);

    mockGoogleProvider(fakeGoogleUser());
    asGuest();

    $this->withSession(socialIntent())
        ->get(route('social.callback', ['provider' => 'google']))
        ->assertRedirect(route('two-factor.challenge'));

    $this->assertGuest();

    expect(session('two_factor.user_id'))->toBe($learner->id);

    $this->post(route('two-factor.challenge.store'), [
        'code' => totpCode($learner->two_factor_secret),
    ])->assertRedirect(route('home'));

    $this->assertAuthenticatedAs($learner);
});

it('restores a locked linked account only after the second factor passes', function (): void {
    Notification::fake();

    $learner = User::factory()->socialOnly()->withTwoFactor()->create([
        'email' => 'aiko@example.com',
    ]);
    $learner->forceFill(['deletion_requested_at' => now()->subDay()])->save();
    $learner->socialAccounts()->create([
        'provider' => 'google',
        'provider_user_id' => 'google-123',
        'email' => 'aiko@example.com',
    ]);

    mockGoogleProvider(fakeGoogleUser());
    asGuest();

    $this->withSession(socialIntent())
        ->get(route('social.callback', ['provider' => 'google']))
        ->assertRedirect(route('two-factor.challenge'));

    $this->assertGuest();
    expect($learner->refresh()->deletion_requested_at)->not->toBeNull();

    $this->post(route('two-factor.challenge.store'), [
        'code' => totpCode($learner->two_factor_secret),
    ])
        ->assertRedirect(route('home'))
        ->assertSessionHas('status', 'Your account has been restored.');

    expect($learner->refresh()->deletion_requested_at)->toBeNull();
    $this->assertAuthenticatedAs($learner);
});
