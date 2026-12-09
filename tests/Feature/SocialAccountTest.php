<?php

declare(strict_types=1);

use App\Enums\SecurityEvent;
use App\Models\SocialAccount;
use App\Models\User;
use App\Notifications\SecurityNotice;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Socialite\Contracts\Provider;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\User as SocialiteUser;
use Mockery\MockInterface;

/**
 * @param  array<string, mixed>  $overrides
 */
function googleAccountUser(array $overrides = []): SocialiteUser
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
function mockGoogleAccountProvider(?SocialiteUser $user = null): MockInterface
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
function linkIntent(): array
{
    return [
        'social.intent' => 'link',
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

it('shows the connected provider and the first-password state', function (): void {
    $learner = User::factory()->socialOnly()->create();
    $learner->socialAccounts()->create([
        'provider' => 'google',
        'provider_user_id' => 'google-999',
        'email' => 'aiko@example.com',
    ]);

    $this->actingAs($learner);

    $response = $this->get(route('settings.security'))
        ->assertOk()
        ->assertInertia(fn (Assert $page): Assert => $page
            ->component('settings/Security')
            ->where('has_password', false)
            ->has('social_accounts', 1)
            ->where('social_accounts.0.provider', 'google')
            ->where('social_accounts.0.label', 'Google')
            ->where('social_accounts.0.email', 'aiko@example.com'));

    expect($response->getContent())->not->toContain('google-999');
});

it('shows no connected provider for a password-only account', function (): void {
    $learner = User::factory()->create();
    $this->actingAs($learner);

    $this->get(route('settings.security'))
        ->assertOk()
        ->assertInertia(fn (Assert $page): Assert => $page
            ->where('has_password', true)
            ->has('social_accounts', 0));
});

it('asks for the password before starting a connection', function (): void {
    $learner = User::factory()->create();
    $this->actingAs($learner);

    $this->get(route('settings.security.social.connect', ['provider' => 'google']))
        ->assertRedirect(route('password.confirm'));
});

it('stays in the app when a listed provider has no credentials', function (): void {
    config([
        'services.google.client_id' => null,
        'services.google.client_secret' => null,
    ]);

    $learner = User::factory()->create();
    $this->actingAs($learner)
        ->withSession(['auth.password_confirmed_at' => time()]);

    $this->get(route('settings.security.social.connect', ['provider' => 'google']))
        ->assertRedirect(route('settings.security'))
        ->assertSessionHas(
            'status',
            'Google sign-in is not available right now. Use your email and password instead.',
        )
        ->assertSessionMissing('social.intent');
});

it('links a verified Google identity to the signed-in learner', function (): void {
    Notification::fake();

    $learner = User::factory()->create();
    mockGoogleAccountProvider(googleAccountUser());
    $this->actingAs($learner)
        ->withSession(['auth.password_confirmed_at' => time()]);

    $this->get(route('settings.security.social.connect', ['provider' => 'google']))
        ->assertRedirect('https://accounts.google.com/o/oauth2/auth')
        ->assertSessionHas([
            'social.intent' => 'link',
            'social.provider' => 'google',
        ]);

    $this->get(route('social.callback', ['provider' => 'google']))
        ->assertRedirect(route('settings.security'))
        ->assertSessionHas('status', 'Google is connected to your account.');

    $this->assertDatabaseHas('social_accounts', [
        'user_id' => $learner->id,
        'provider' => 'google',
        'provider_user_id' => 'google-123',
        'email' => 'aiko@example.com',
    ]);

    Notification::assertSentTo(
        $learner,
        SecurityNotice::class,
        fn (SecurityNotice $notice): bool => $notice->event === SecurityEvent::SocialAccountConnected,
    );
});

it('refuses a Google email it has not verified', function (): void {
    $learner = User::factory()->create();
    mockGoogleAccountProvider(googleAccountUser(['email_verified' => false]));
    $this->actingAs($learner);

    $this->withSession(linkIntent())
        ->get(route('social.callback', ['provider' => 'google']))
        ->assertRedirect(route('settings.security'))
        ->assertSessionHasErrors([
            'provider' => 'Google did not share a verified email address. Try connecting again.',
        ]);

    expect(SocialAccount::query()->where('user_id', $learner->id)->exists())->toBeFalse();
});

it('refuses an identity already connected to another learner', function (): void {
    $owner = User::factory()->create();
    $owner->socialAccounts()->create([
        'provider' => 'google',
        'provider_user_id' => 'google-123',
        'email' => 'aiko@example.com',
    ]);

    $learner = User::factory()->create();
    mockGoogleAccountProvider(googleAccountUser());
    $this->actingAs($learner);

    $this->withSession(linkIntent())
        ->get(route('social.callback', ['provider' => 'google']))
        ->assertRedirect(route('settings.security'))
        ->assertSessionHasErrors([
            'provider' => 'This Google account is already connected to another account.',
        ]);

    expect(SocialAccount::query()->where('user_id', $learner->id)->exists())->toBeFalse();
});

it('refreshes the stored address when the same identity reconnects', function (): void {
    Notification::fake();

    $learner = User::factory()->create();
    $learner->socialAccounts()->create([
        'provider' => 'google',
        'provider_user_id' => 'google-123',
        'email' => 'old@example.com',
    ]);

    $provider = Mockery::mock(Provider::class);
    $provider->shouldReceive('user')->andReturn(
        googleAccountUser(['email' => 'first@example.com']),
        googleAccountUser(['email' => 'second@example.com']),
    );
    Socialite::shouldReceive('driver')->with('google')->andReturn($provider);

    $this->actingAs($learner)
        ->withSession(linkIntent())
        ->get(route('social.callback', ['provider' => 'google']))
        ->assertRedirect(route('settings.security'));

    $this->withSession(linkIntent())
        ->get(route('social.callback', ['provider' => 'google']))
        ->assertRedirect(route('settings.security'));

    expect(SocialAccount::query()->where('user_id', $learner->id)->count())->toBe(1)
        ->and(SocialAccount::query()->where('user_id', $learner->id)->sole()->email)
        ->toBe('second@example.com');

    Notification::assertNotSentTo($learner, SecurityNotice::class);
});

it('refuses to disconnect the only way to sign in', function (): void {
    $learner = User::factory()->socialOnly()->create();
    $learner->socialAccounts()->create([
        'provider' => 'google',
        'provider_user_id' => 'google-123',
        'email' => 'aiko@example.com',
    ]);

    $this->actingAs($learner);

    $this->from(route('settings.security'))
        ->delete(route('settings.security.social.disconnect', ['provider' => 'google']))
        ->assertRedirect(route('settings.security'))
        ->assertSessionHasErrors([
            'provider' => 'Set a password before disconnecting Google. It is the only way you can sign in.',
        ]);

    expect(SocialAccount::query()->where('user_id', $learner->id)->exists())->toBeTrue();
});

it('disconnects Google when a password still signs the learner in', function (): void {
    Notification::fake();

    $learner = User::factory()->create();
    $learner->socialAccounts()->create([
        'provider' => 'google',
        'provider_user_id' => 'google-123',
        'email' => 'aiko@example.com',
    ]);

    $this->actingAs($learner);

    $this->from(route('settings.security'))
        ->delete(route('settings.security.social.disconnect', ['provider' => 'google']))
        ->assertRedirect(route('settings.security'))
        ->assertSessionHas('status', 'Google has been disconnected.');

    expect(SocialAccount::query()->where('user_id', $learner->id)->exists())->toBeFalse();

    Notification::assertSentTo(
        $learner,
        SecurityNotice::class,
        fn (SecurityNotice $notice): bool => $notice->event === SecurityEvent::SocialAccountDisconnected,
    );
});

it('answers an unlisted provider or a missing link as missing', function (): void {
    $learner = User::factory()->create();
    $this->actingAs($learner);

    $this->delete(route('settings.security.social.disconnect', ['provider' => 'github']))
        ->assertNotFound();

    $this->delete(route('settings.security.social.disconnect', ['provider' => 'google']))
        ->assertNotFound();
});

it('sets the first password and then allows password sign-in', function (): void {
    Notification::fake();

    $learner = User::factory()->socialOnly()->create([
        'email' => 'social@example.com',
    ]);
    $learner->socialAccounts()->create([
        'provider' => 'google',
        'provider_user_id' => 'google-123',
        'email' => 'social@example.com',
    ]);

    $this->actingAs($learner);

    $this->from(route('settings.security'))
        ->patch(route('settings.security.password.set'), [
            'password' => 'new-password',
            'password_confirmation' => 'new-password',
        ])
        ->assertRedirect(route('settings.security'))
        ->assertSessionHas(
            'status',
            'Your password has been set. You can now sign in with it.',
        );

    expect(Hash::check('new-password', $learner->refresh()->password))->toBeTrue();

    Notification::assertSentTo(
        $learner,
        SecurityNotice::class,
        fn (SecurityNotice $notice): bool => $notice->event === SecurityEvent::PasswordChanged,
    );

    asGuest();

    $this->post(route('login.store'), [
        'email' => 'social@example.com',
        'password' => 'new-password',
    ])->assertRedirect(route('home'));

    $this->assertAuthenticatedAs($learner);
});

it('does not set a first password when one already exists', function (): void {
    $learner = User::factory()->create();
    $this->actingAs($learner);

    $this->from(route('settings.security'))
        ->patch(route('settings.security.password.set'), [
            'password' => 'new-password',
            'password_confirmation' => 'new-password',
        ])
        ->assertNotFound();
});

it('still resets the password of a social-only account', function (): void {
    Notification::fake();

    $learner = User::factory()->socialOnly()->create([
        'email' => 'social@example.com',
    ]);
    $token = Password::broker()->createToken($learner);

    asGuest();

    $this->post(route('password.store'), [
        'token' => $token,
        'email' => 'social@example.com',
        'password' => 'recovered-password',
        'password_confirmation' => 'recovered-password',
    ])->assertRedirect(route('home'));

    expect(Hash::check('recovered-password', $learner->refresh()->password))->toBeTrue();
    $this->assertAuthenticatedAs($learner);
});

it('removes social links when the account is purged', function (): void {
    $due = User::factory()->create(['email' => 'due@example.com']);
    $due->forceFill(['deletion_requested_at' => now()->subDays(8)])->save();
    $due->socialAccounts()->create([
        'provider' => 'google',
        'provider_user_id' => 'google-123',
        'email' => 'due@example.com',
    ]);

    asGuest();

    $this->artisan('accounts:purge')->assertSuccessful();

    expect(SocialAccount::query()->where('user_id', $due->id)->exists())->toBeFalse();
});
