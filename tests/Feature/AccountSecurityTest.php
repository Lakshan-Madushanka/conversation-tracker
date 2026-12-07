<?php

declare(strict_types=1);

use App\Enums\SecurityEvent;
use App\Models\User;
use App\Notifications\SecurityNotice;
use App\Support\SessionToken;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;

/**
 * Add a live session row the way the database driver would.
 */
function activeSessionRow(
    User $user,
    string $id,
    ?int $lastActivity = null,
    ?string $userAgent = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0.0.0 Safari/537.36',
    ?string $ip = '203.0.113.5',
): void {
    DB::table('sessions')->insert([
        'id' => $id,
        'user_id' => $user->id,
        'ip_address' => $ip,
        'user_agent' => $userAgent,
        'payload' => '',
        'last_activity' => $lastActivity ?? now()->getTimestamp(),
    ]);
}

it('lists only this learner’s live sessions, named by their public hash', function (): void {
    $learner = User::factory()->create();
    $stranger = User::factory()->create();

    $currentId = Str::random(40);
    $otherId = Str::random(40);

    activeSessionRow($learner, $currentId);
    activeSessionRow($learner, $otherId, now()->subMinute()->getTimestamp(), 'Mozilla/5.0 (iPhone; CPU iPhone OS 17_0 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/17.0 Mobile/15E148 Safari/604.1', '198.51.100.7');
    activeSessionRow($learner, Str::random(40), now()->subMinutes((int) config('session.lifetime') + 1)->getTimestamp());
    activeSessionRow($stranger, Str::random(40));

    $this->actingAs($learner)
        ->withCookie(config('session.cookie'), $currentId);

    $response = $this->get(route('settings.security'))->assertOk();

    $response->assertInertia(fn (Assert $page): Assert => $page
        ->component('settings/Security')
        ->has('sessions', 2)
        ->where('sessions.0.id', SessionToken::publicId($currentId))
        ->where('sessions.0.device', 'Chrome on Windows')
        ->where('sessions.0.ip_address', '203.0.113.5')
        ->where('sessions.0.is_current', true)
        ->where('sessions.1.id', SessionToken::publicId($otherId))
        ->where('sessions.1.device', 'Safari on iPhone')
        ->where('sessions.1.ip_address', '198.51.100.7')
        ->where('sessions.1.is_current', false));

    expect($response->getContent())
        ->not->toContain($currentId)
        ->not->toContain($otherId);
});

it('requires the current password and the policy before changing it', function (): void {
    $learner = User::factory()->create(['password' => 'old-password']);
    $this->actingAs($learner);

    $this->from(route('settings.security'))
        ->patch(route('settings.security.password'), [
            'current_password' => 'not-my-password',
            'password' => 'new-password',
            'password_confirmation' => 'new-password',
        ])
        ->assertSessionHasErrors('current_password');

    $this->from(route('settings.security'))
        ->patch(route('settings.security.password'), [
            'current_password' => 'old-password',
            'password' => 'short',
            'password_confirmation' => 'short',
        ])
        ->assertSessionHasErrors('password');

    $this->from(route('settings.security'))
        ->patch(route('settings.security.password'), [
            'current_password' => 'old-password',
            'password' => 'new-password',
            'password_confirmation' => 'different-password',
        ])
        ->assertSessionHasErrors('password');

    $this->from(route('settings.security'))
        ->patch(route('settings.security.password'), [
            'current_password' => 'old-password',
            'password' => 'old-password',
            'password_confirmation' => 'old-password',
        ])
        ->assertSessionHasErrors('password');

    expect(Hash::check('old-password', $learner->refresh()->password))->toBeTrue();
});

it('changes the password, ends other devices and keeps this one signed in', function (): void {
    Notification::fake();

    $learner = User::factory()->create(['password' => 'old-password']);
    $rememberBefore = $learner->remember_token;

    $currentId = Str::random(40);
    $otherId = Str::random(40);

    activeSessionRow($learner, $currentId);
    activeSessionRow($learner, $otherId);

    $this->actingAs($learner)
        ->withCookie(config('session.cookie'), $currentId);

    $this->from(route('settings.security'))
        ->patch(route('settings.security.password'), [
            'current_password' => 'old-password',
            'password' => 'new-password',
            'password_confirmation' => 'new-password',
        ])
        ->assertRedirect(route('settings.security'))
        ->assertSessionHas(
            'status',
            'Your password has been changed. Other devices have been signed out.',
        );

    $learner->refresh();

    expect(Hash::check('new-password', $learner->password))->toBeTrue()
        ->and($learner->remember_token)->not->toBe($rememberBefore)
        ->and(DB::table('sessions')->where('id', $currentId)->exists())->toBeTrue()
        ->and(DB::table('sessions')->where('id', $otherId)->exists())->toBeFalse();

    Notification::assertSentTo(
        $learner,
        SecurityNotice::class,
        fn (SecurityNotice $notice): bool => $notice->event === SecurityEvent::PasswordChanged,
    );
});

it('revokes one other device and rotates the remember token', function (): void {
    $learner = User::factory()->create();
    $rememberBefore = $learner->remember_token;

    $currentId = Str::random(40);
    $otherId = Str::random(40);

    activeSessionRow($learner, $currentId);
    activeSessionRow($learner, $otherId);

    $this->actingAs($learner)
        ->withCookie(config('session.cookie'), $currentId);

    $this->from(route('settings.security'))
        ->delete(route('settings.security.sessions.destroy', [
            'sessionToken' => SessionToken::publicId($otherId),
        ]))
        ->assertRedirect(route('settings.security'))
        ->assertSessionHas('status', 'That device has been signed out.');

    expect(DB::table('sessions')->where('id', $otherId)->exists())->toBeFalse()
        ->and(DB::table('sessions')->where('id', $currentId)->exists())->toBeTrue()
        ->and($learner->refresh()->remember_token)->not->toBe($rememberBefore);
});

it('signs out every other device at once', function (): void {
    $learner = User::factory()->create();
    $rememberBefore = $learner->remember_token;

    $currentId = Str::random(40);
    $firstOther = Str::random(40);
    $secondOther = Str::random(40);

    activeSessionRow($learner, $currentId);
    activeSessionRow($learner, $firstOther);
    activeSessionRow($learner, $secondOther);

    $this->actingAs($learner)
        ->withCookie(config('session.cookie'), $currentId);

    $this->from(route('settings.security'))
        ->delete(route('settings.security.sessions.destroyOthers'))
        ->assertRedirect(route('settings.security'))
        ->assertSessionHas('status', '2 other devices have been signed out.');

    expect(DB::table('sessions')->where('id', $currentId)->exists())->toBeTrue()
        ->and(DB::table('sessions')->where('id', $firstOther)->exists())->toBeFalse()
        ->and(DB::table('sessions')->where('id', $secondOther)->exists())->toBeFalse()
        ->and($learner->refresh()->remember_token)->not->toBe($rememberBefore);
});

it('signs this device out when its own session is revoked', function (): void {
    $learner = User::factory()->create();
    $currentId = Str::random(40);

    activeSessionRow($learner, $currentId);

    $this->actingAs($learner)
        ->withCookie(config('session.cookie'), $currentId);

    $this->delete(route('settings.security.sessions.destroy', [
        'sessionToken' => SessionToken::publicId($currentId),
    ]))
        ->assertRedirect(route('login'))
        ->assertSessionHas('status', 'You have been signed out on this device.');

    $this->assertGuest();

    expect(DB::table('sessions')->where('id', $currentId)->exists())->toBeFalse();
});

it('answers a guessed or another learner’s public id as missing', function (): void {
    $learner = User::factory()->create();
    $stranger = User::factory()->create();

    $learnerId = Str::random(40);
    $strangerId = Str::random(40);

    activeSessionRow($learner, $learnerId);
    activeSessionRow($stranger, $strangerId);

    $this->actingAs($learner)
        ->withCookie(config('session.cookie'), $learnerId);

    $this->delete(route('settings.security.sessions.destroy', [
        'sessionToken' => hash('sha256', 'no-such-session'),
    ]))->assertNotFound();

    $this->delete(route('settings.security.sessions.destroy', [
        'sessionToken' => SessionToken::publicId($strangerId),
    ]))->assertNotFound();

    expect(DB::table('sessions')->where('id', $learnerId)->exists())->toBeTrue()
        ->and(DB::table('sessions')->where('id', $strangerId)->exists())->toBeTrue();
});
