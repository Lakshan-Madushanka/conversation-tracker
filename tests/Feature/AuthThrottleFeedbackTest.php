<?php

declare(strict_types=1);

use App\Models\User;
use Database\Factories\UserFactory;
use Illuminate\Http\RedirectResponse;
use Illuminate\Routing\Redirector;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\URL;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;

/**
 * The answer a learner gets once a limiter's budget is spent: they stay on the
 * screen they were using, the wait is named in seconds, and nothing says how
 * many attempts were left. The seconds come from the limiter's own window, so
 * the clock is frozen in these tests rather than guessed at.
 */
function assertThrottleRefusal(TestResponse $response, ?string $field, int $seconds = 60): void
{
    $message = sprintf(
        'Too many attempts. Try again in %d %s.',
        $seconds,
        $seconds === 1 ? 'second' : 'seconds',
    );

    $response
        ->assertStatus(429)
        ->assertHeader('Retry-After', (string) $seconds)
        ->assertHeaderMissing('X-RateLimit-Limit')
        ->assertHeaderMissing('X-RateLimit-Remaining');

    expect(session('throttle'))->toBe([
        'seconds' => $seconds,
        'field' => $field,
        'message' => $message,
    ]);

    if ($field === null) {
        $response->assertSessionHas('status', $message);

        return;
    }

    $response->assertSessionHasErrors([$field => $message]);
}

/**
 * Fill a sign-in budget with refused passwords. The last attempt of the budget
 * still gets an answer, so this stops one short of a refusal.
 */
function fillSignInBudget(string $email, int $times): void
{
    for ($attempt = 1; $attempt <= $times; $attempt++) {
        test()->post(route('login.store'), [
            'email' => $email,
            'password' => 'wrong-password',
        ])->assertRedirect();
    }
}

it('answers a spent sign-in budget on the email field', function (): void {
    $this->freezeTime();

    User::factory()->create([
        'email' => 'budget@example.com',
        'password' => 'secret-password',
    ]);

    asGuest();
    fillSignInBudget('budget@example.com', 5);

    assertThrottleRefusal(
        $this->post(route('login.store'), [
            'email' => 'budget@example.com',
            'password' => 'wrong-password',
        ]),
        'email',
    );
});

it('keeps the second email on an address at its own sign-in budget', function (): void {
    $this->freezeTime();

    User::factory()->create([
        'email' => 'first@example.com',
        'password' => 'secret-password',
    ]);
    User::factory()->create([
        'email' => 'second@example.com',
        'password' => 'secret-password',
    ]);

    asGuest();
    fillSignInBudget('first@example.com', 5);

    // The first address really is spent, or the second proves nothing.
    $this->post(route('login.store'), [
        'email' => 'first@example.com',
        'password' => 'wrong-password',
    ])->assertStatus(429);

    $this->post(route('login.store'), [
        'email' => 'second@example.com',
        'password' => 'wrong-password',
    ])
        ->assertRedirect()
        ->assertSessionHasErrors([
            'email' => 'These credentials do not match our records.',
        ]);
});

it('answers a spent budget the same with and without an account behind the address', function (): void {
    $this->freezeTime();

    User::factory()->create([
        'email' => 'real-person@example.com',
        'password' => 'secret-password',
    ]);

    asGuest();
    fillSignInBudget('real-person@example.com', 5);

    $this->post(route('login.store'), [
        'email' => 'real-person@example.com',
        'password' => 'wrong-password',
    ])->assertStatus(429);
    $knownMessage = session('throttle')['message'];

    asGuest();
    fillSignInBudget('nobody-here@example.com', 5);

    $this->post(route('login.store'), [
        'email' => 'nobody-here@example.com',
        'password' => 'wrong-password',
    ])->assertStatus(429);

    expect(session('throttle')['message'])
        ->toBe($knownMessage)
        ->not->toContain('@');
});

it('hands a learner who got in a full sign-in budget for the next screen', function (): void {
    $this->freezeTime();

    User::factory()->create([
        'email' => 'returning@example.com',
        'password' => 'secret-password',
    ]);

    asGuest();
    fillSignInBudget('returning@example.com', 4);

    $this->post(route('login.store'), [
        'email' => 'returning@example.com',
        'password' => 'secret-password',
    ])->assertRedirect(route('home'));

    $this->post(route('logout'))->assertRedirect('/');

    // Without the clear this is the sixth attempt in the window, so the learner
    // would be told to wait rather than be answered about the password.
    $this->post(route('login.store'), [
        'email' => 'returning@example.com',
        'password' => 'wrong-password',
    ])
        ->assertRedirect()
        ->assertSessionHasErrors([
            'email' => 'These credentials do not match our records.',
        ]);
});

it('reports the time still left when a locked form is hammered', function (): void {
    $this->freezeTime();

    User::factory()->create([
        'email' => 'window@example.com',
        'password' => 'secret-password',
    ]);

    asGuest();
    fillSignInBudget('window@example.com', 5);

    assertThrottleRefusal(
        $this->post(route('login.store'), [
            'email' => 'window@example.com',
            'password' => 'wrong-password',
        ]),
        'email',
    );

    $this->travel(20)->seconds();

    // A refused attempt is never counted, so the wait cannot be pushed back.
    foreach (range(1, 3) as $attempt) {
        $this->post(route('login.store'), [
            'email' => 'window@example.com',
            'password' => 'wrong-password',
        ])->assertStatus(429);
    }

    $this->travel(20)->seconds();

    assertThrottleRefusal(
        $this->post(route('login.store'), [
            'email' => 'window@example.com',
            'password' => 'wrong-password',
        ]),
        'email',
        20,
    );

    $this->travel(40)->seconds();

    $this->post(route('login.store'), [
        'email' => 'window@example.com',
        'password' => 'wrong-password',
    ])
        ->assertRedirect()
        ->assertSessionHasErrors([
            'email' => 'These credentials do not match our records.',
        ]);
});

it('refuses an eleventh registration from one address', function (): void {
    $this->freezeTime();
    Notification::fake();

    asGuest();

    foreach (range(1, 10) as $attempt) {
        $this->post(route('register.store'), [
            'email' => 'crowded@example.com',
        ])->assertRedirect();
    }

    assertThrottleRefusal(
        $this->post(route('register.store'), [
            'email' => 'crowded@example.com',
        ]),
        'email',
    );

    expect(User::query()->where('email', 'crowded@example.com')->exists())->toBeFalse();
});

it('refuses a sixth reset request and leaves the link it sent on its own budget', function (): void {
    $this->freezeTime();
    Notification::fake();

    $learner = User::factory()->create([
        'email' => 'recover@example.com',
        'password' => 'previous-password',
    ]);

    asGuest();

    foreach (range(1, 5) as $attempt) {
        $this->post(route('password.email'), [
            'email' => 'recover@example.com',
        ])->assertRedirect();
    }

    assertThrottleRefusal(
        $this->post(route('password.email'), [
            'email' => 'recover@example.com',
        ]),
        'email',
    );

    // The link the learner was already holding carries its own key, so a spent
    // request budget cannot strand them outside the reset screen.
    $token = Password::broker()->createToken($learner);

    $this->post(route('password.store'), [
        'token' => $token,
        'email' => 'recover@example.com',
        'password' => 'brand-new-password',
        'password_confirmation' => 'brand-new-password',
    ])->assertRedirect(route('home'));

    expect(Hash::check('brand-new-password', $learner->refresh()->password))->toBeTrue();
});

it('limits an email change with the verification budget it shares', function (): void {
    $this->freezeTime();
    Notification::fake();

    $learner = User::factory()->create([
        'email' => 'switching@example.com',
        'password' => 'secret-password',
    ]);

    $this->actingAs($learner);

    $this->post(route('verification.send'))->assertRedirect();

    $this->from(route('settings.account'))
        ->patch(route('settings.account.email'), [
            'email' => 'moved@example.com',
            'password' => 'secret-password',
        ])
        ->assertRedirect(route('settings.account'));

    expect($learner->refresh()->pending_email)->toBe('moved@example.com');

    assertThrottleRefusal(
        $this->patch(route('settings.account.email'), [
            'email' => 'later@example.com',
            'password' => 'secret-password',
        ]),
        'email',
    );

    expect($learner->refresh()->pending_email)->toBe('moved@example.com');
});

it('refuses a sixth guess at the current password on the field it checks', function (): void {
    $this->freezeTime();
    Notification::fake();

    $learner = User::factory()->create([
        'email' => 'rotate@example.com',
        'password' => 'secret-password',
    ]);

    $this->actingAs($learner);

    $guess = fn (): TestResponse => $this->from(route('settings.security'))
        ->patch(route('settings.security.password'), [
            'current_password' => 'not-my-password',
            'password' => 'brand-new-password',
            'password_confirmation' => 'brand-new-password',
        ]);

    foreach (range(1, 5) as $attempt) {
        $guess()->assertRedirect(route('settings.security'));
    }

    assertThrottleRefusal($guess(), 'current_password');

    expect(Hash::check('secret-password', $learner->refresh()->password))->toBeTrue();
});

it('refuses a sixth guess at a confirmed password', function (): void {
    $this->freezeTime();

    $learner = User::factory()->create([
        'email' => 'confirm@example.com',
        'password' => 'secret-password',
    ]);

    $this->actingAs($learner);

    foreach (range(1, 5) as $attempt) {
        $this->from(route('password.confirm'))
            ->post(route('password.confirm.store'), [
                'password' => 'not-my-password',
            ])
            ->assertSessionHasErrors(['password' => 'The password is incorrect.']);
    }

    assertThrottleRefusal(
        $this->post(route('password.confirm.store'), [
            'password' => 'not-my-password',
        ]),
        'password',
    );
});

it('keeps a shared address from spending the challenge budget of another account', function (): void {
    $this->freezeTime();

    $first = User::factory()->withTwoFactor()->create([
        'email' => 'one-2fa@example.com',
        'password' => 'secret-password',
    ]);
    $second = User::factory()->withTwoFactor()->create([
        'email' => 'two-2fa@example.com',
        'password' => 'secret-password',
    ]);

    $code = totpCode(UserFactory::TWO_FACTOR_SECRET);
    $wrong = (((int) $code[0] + 1) % 10).substr($code, 1);

    asGuest();

    $this->post(route('login.store'), [
        'email' => $first->email,
        'password' => 'secret-password',
    ])->assertRedirect(route('two-factor.challenge'));

    foreach (range(1, 5) as $attempt) {
        $this->post(route('two-factor.challenge.store'), ['code' => $wrong])->assertRedirect();
    }

    assertThrottleRefusal(
        $this->post(route('two-factor.challenge.store'), ['code' => $wrong]),
        'code',
    );

    $this->post(route('login.store'), [
        'email' => $second->email,
        'password' => 'secret-password',
    ])->assertRedirect(route('two-factor.challenge'));

    $this->post(route('two-factor.challenge.store'), ['code' => $wrong])
        ->assertRedirect()
        ->assertSessionHasErrors([
            'code' => 'That code did not match. Try again or use a recovery code.',
        ]);

    $this->assertGuest();
});

it('spends one verification-link budget across both signed links', function (): void {
    $this->freezeTime();

    $learner = User::factory()->create();
    $learner->forceFill(['pending_email' => 'pending@example.com'])->save();

    $this->actingAs($learner);

    $verify = URL::temporarySignedRoute('verification.verify', now()->addMinutes(60), [
        'id' => $learner->id,
        'hash' => sha1($learner->email),
    ]);
    $confirm = URL::temporarySignedRoute('settings.account.email.confirm', now()->addMinutes(60), [
        'id' => $learner->id,
        'hash' => sha1('pending@example.com'),
    ]);

    // Five visits to one signed link and one to the other fill the shared
    // budget, so neither address can be walked past it unnoticed.
    foreach ([...array_fill(0, 5, $verify), $confirm] as $url) {
        $this->get($url)->assertRedirect();
    }

    assertThrottleRefusal($this->get($confirm), null);
});

it('renders a calm page instead of the framework default when a limit has no response of its own', function (): void {
    $this->freezeTime();
    $this->withoutVite();

    Route::middleware(['web', 'throttle:2,1'])
        ->get('/throttle-feedback-probe', fn (): Redirector|RedirectResponse => redirect('/'));

    foreach (range(1, 2) as $attempt) {
        $this->get('/throttle-feedback-probe')->assertRedirect('/');
    }

    $this->get('/throttle-feedback-probe')
        ->assertStatus(429)
        ->assertInertia(fn (Assert $page): Assert => $page
            ->component('errors/TooManyRequests')
            ->where('retry_after', 60));
});
