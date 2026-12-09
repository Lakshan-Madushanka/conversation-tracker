<?php

declare(strict_types=1);

use App\Models\User;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Validator;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * The production tier, with both outbound checks answered so nothing leaves
 * the process. Naming a breached password makes the range endpoint answer with
 * that password's own hash suffix.
 */
function productionTier(?string $breached = null, bool $unreachable = false): void
{
    app()['env'] = 'production';

    // A simulated production environment also switches off the framework's
    // "skip forgery checks while testing" guard. CSRF is not what these tests
    // are about, so only that middleware steps aside.
    test()->withoutMiddleware(PreventRequestForgery::class);

    config(['services.turnstile.secret_key' => 'a-secret']);

    // DNS answers without leaving the process. A reserved top-level domain is
    // still refused by the mail-exchanger rule before any lookup, so the
    // refusal cases stay honest while the acceptance cases stay offline.
    Validator::fakeDnsLookups();

    $breachList = $unreachable
        ? Http::response('unavailable', 503)
        : Http::response(
            $breached === null
                ? '0000000000000000000000000000000000000:1'
                : substr(strtoupper(sha1($breached)), 5).':1042',
        );

    Http::fake([
        'challenges.cloudflare.com/*' => Http::response(['success' => true]),
        'api.pwnedpasswords.com/range/*' => $breachList,
    ]);
}

/**
 * The four places a learner chooses a password, each reached through the route
 * the learner uses. The key names the screen in a failure message.
 *
 * @return array<string, TestResponse>
 */
function passwordSubmissions(TestCase $test, string $password): array
{
    Notification::fake();

    $learner = User::factory()->create([
        'password' => 'previous-password',
    ]);
    $socialOnly = User::factory()->socialOnly()->create();
    $token = Password::broker()->createToken($learner);

    asGuest();

    $submissions = [
        'registration' => $test->post(route('register.store'), [
            'name' => 'Tier Learner',
            'email' => 'tier@example.com',
            'password' => $password,
            'password_confirmation' => $password,
            'cf-turnstile-response' => 'a-token',
        ]),
        'a reset' => $test->post(route('password.store'), [
            'token' => $token,
            'email' => $learner->email,
            'password' => $password,
            'password_confirmation' => $password,
            'cf-turnstile-response' => 'a-token',
        ]),
    ];

    $test->actingAs($learner);

    $submissions['a change'] = $test->from(route('settings.security'))
        ->patch(route('settings.security.password'), [
            'current_password' => 'previous-password',
            'password' => $password,
            'password_confirmation' => $password,
        ]);

    $test->actingAs($socialOnly);

    $submissions['the first password'] = $test->from(route('settings.security'))
        ->patch(route('settings.security.password.set'), [
            'password' => $password,
            'password_confirmation' => $password,
        ]);

    return $submissions;
}

/**
 * Addresses the production ownership tier refuses: a homoglyph of a real
 * domain, and a reserved domain that answers for no mail.
 */
dataset('refused addresses', [
    'a homoglyph of a real domain' => ['user@аррӏе.com'],
    'a domain with no mail exchanger' => ['learner@mail.example'],
]);

it('refuses every shape the production password floor rejects at registration', function (string $password): void {
    productionTier();
    asGuest();

    $this->post(route('register.store'), [
        'name' => 'Weak Learner',
        'email' => 'weak-shape@example.com',
        'password' => $password,
        'password_confirmation' => $password,
        'cf-turnstile-response' => 'a-token',
    ])->assertSessionHasErrors('password');

    expect(User::query()->where('email', 'weak-shape@example.com')->exists())->toBeFalse();
})->with([
    'below the twelve-character floor' => ['Abcdefgh1!'],
    'above the length cap' => [str_repeat('Ab1$', 65)],
    'a single case' => ['abcdefghijklm1!'],
    'no number' => ['Abcdefghijklm!'],
    'no symbol' => ['Abcdefghijklm1'],
]);

it('refuses a password that appears in a known breach list', function (): void {
    productionTier(breached: 'Password123!');
    asGuest();

    $this->post(route('register.store'), [
        'name' => 'Breached Learner',
        'email' => 'breached@example.com',
        'password' => 'Password123!',
        'password_confirmation' => 'Password123!',
        'cf-turnstile-response' => 'a-token',
    ])->assertSessionHasErrors('password');

    expect(User::query()->where('email', 'breached@example.com')->exists())->toBeFalse();
});

it('holds every password field to the production floor', function (): void {
    productionTier();

    foreach (passwordSubmissions($this, 'Abcdefgh1!') as $response) {
        $response->assertSessionHasErrors('password');
    }
});

it('accepts a password that meets the production floor at every field', function (): void {
    productionTier();

    $responses = passwordSubmissions($this, 'Correct-Horse-1!');

    $responses['registration']->assertRedirect(route('verification.notice'));
    expect(User::query()->where('email', 'tier@example.com')->exists())->toBeTrue();

    $responses['a reset']->assertRedirect(route('home'));
    $responses['a change']->assertRedirect(route('settings.security'));
    $responses['the first password']->assertRedirect(route('settings.security'));
});

it('keeps the eight-character floor outside production and makes no network call', function (): void {
    Http::fake();
    Http::preventStrayRequests();
    Notification::fake();

    asGuest();

    $this->post(route('register.store'), [
        'name' => 'Simple Learner',
        'email' => 'simple@example.com',
        'password' => 'abcdefgh',
        'password_confirmation' => 'abcdefgh',
    ])->assertRedirect(route('verification.notice'));

    $learner = User::factory()->create(['password' => 'abcdefgh']);
    $token = Password::broker()->createToken($learner);

    $this->post(route('password.store'), [
        'token' => $token,
        'email' => $learner->email,
        'password' => 'abcdefgh',
        'password_confirmation' => 'abcdefgh',
    ])->assertRedirect(route('home'));

    $this->actingAs($learner)
        ->from(route('settings.security'))
        ->patch(route('settings.security.password'), [
            'current_password' => 'abcdefgh',
            'password' => 'ijklmnop',
            'password_confirmation' => 'ijklmnop',
        ])
        ->assertRedirect(route('settings.security'));

    $this->actingAs(User::factory()->socialOnly()->create())
        ->patch(route('settings.security.password.set'), [
            'password' => 'abcdefgh',
            'password_confirmation' => 'abcdefgh',
        ])
        ->assertRedirect(route('settings.security'));

    Http::assertNothingSent();
});

it('refuses a breach-list outage with a calm retry and writes nothing', function (): void {
    productionTier(unreachable: true);

    Notification::fake();
    asGuest();

    $this->post(route('register.store'), [
        'name' => 'Outage Learner',
        'email' => 'outage@example.com',
        'password' => 'Correct-Horse-1!',
        'password_confirmation' => 'Correct-Horse-1!',
        'cf-turnstile-response' => 'a-token',
    ])
        ->assertSessionHasErrors([
            'password' => 'We could not check that password right now. Please try again.',
        ])
        ->assertDontSee('Correct-Horse-1!');

    expect(User::query()->where('email', 'outage@example.com')->exists())->toBeFalse();

    Notification::assertNothingSent();
});

it('refuses a spoofed or mail-less address at registration and answers nothing about accounts', function (string $address): void {
    productionTier();
    Notification::fake();
    asGuest();

    $this->post(route('register.store'), [
        'name' => 'Spoof Learner',
        'email' => $address,
        'password' => 'Correct-Horse-1!',
        'password_confirmation' => 'Correct-Horse-1!',
        'cf-turnstile-response' => 'a-token',
    ])->assertSessionHasErrors('email');

    expect(User::query()->where('email', $address)->exists())->toBeFalse();

    Notification::assertNothingSent();
})->with('refused addresses');

it('refuses the same addresses when an account takes on a new one', function (string $address): void {
    productionTier();
    Notification::fake();

    $learner = User::factory()->create(['password' => 'previous-password']);

    $this->actingAs($learner)
        ->from(route('settings.account'))
        ->patch(route('settings.account.email'), [
            'email' => $address,
            'password' => 'previous-password',
        ])
        ->assertSessionHasErrors('email');

    expect($learner->refresh()->pending_email)->toBeNull();
})->with('refused addresses');

it('accepts a plus tag on a domain that answers for mail', function (): void {
    productionTier();
    Notification::fake();
    asGuest();

    $this->post(route('register.store'), [
        'name' => 'Tagged Learner',
        'email' => 'learner+tag@example.org',
        'password' => 'Correct-Horse-1!',
        'password_confirmation' => 'Correct-Horse-1!',
        'cf-turnstile-response' => 'a-token',
    ])->assertRedirect(route('verification.notice'));

    expect(User::query()->where('email', 'learner+tag@example.org')->exists())->toBeTrue();
});

it('performs no DNS lookup when an address is only used to find an account', function (): void {
    productionTier();

    $learner = User::factory()->create([
        'email' => 'learner@mail.example',
        'password' => 'previous-password',
    ]);

    asGuest();

    $this->post(route('login.store'), [
        'email' => 'learner@mail.example',
        'password' => 'wrong-password',
        'cf-turnstile-response' => 'a-token',
    ])->assertSessionHasErrors([
        'email' => 'These credentials do not match our records.',
    ]);

    $this->post(route('password.email'), [
        'email' => 'learner@mail.example',
        'cf-turnstile-response' => 'a-token',
    ])->assertSessionHasNoErrors();

    $token = Password::broker()->createToken($learner);

    $this->post(route('password.store'), [
        'token' => $token,
        'email' => 'learner@mail.example',
        'password' => 'Correct-Horse-1!',
        'password_confirmation' => 'Correct-Horse-1!',
        'cf-turnstile-response' => 'a-token',
    ])->assertRedirect(route('home'));
});

it('applies the email tier outside production as simply as the password tier', function (string $address): void {
    Notification::fake();
    asGuest();

    $this->post(route('register.store'), [
        'name' => 'Local Learner',
        'email' => $address,
        'password' => 'abcdefgh',
        'password_confirmation' => 'abcdefgh',
    ])->assertRedirect(route('verification.notice'));

})->with('refused addresses');
