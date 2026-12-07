<?php

declare(strict_types=1);

use App\Enums\SecurityEvent;
use App\Models\KnownDevice;
use App\Models\User;
use App\Notifications\SecurityNotice;
use App\Support\KnownDeviceCookie;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;

it('recognises a first sign-in as a new device, remembers it and says so', function (): void {
    Notification::fake();

    $learner = User::factory()->create([
        'email' => 'device@example.com',
        'password' => 'secret-password',
    ]);

    asGuest();

    $response = $this->withHeader(
        'User-Agent',
        'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0.0.0 Safari/537.36',
    )->post(route('login.store'), [
        'email' => 'device@example.com',
        'password' => 'secret-password',
    ]);

    $response->assertRedirect(route('home'))
        ->assertCookie(KnownDeviceCookie::NAME);

    $rawToken = $response->getCookie(KnownDeviceCookie::NAME)?->getValue();

    expect($rawToken)->toBeString()->not->toBe('');

    $device = KnownDevice::query()->where('user_id', $learner->id)->sole();

    expect($device->token_hash)->toBe(hash('sha256', $rawToken))
        ->and($device->user_agent)->toContain('Chrome')
        ->and($device->ip_address)->toBe('127.0.0.1');

    Notification::assertSentTo(
        $learner,
        SecurityNotice::class,
        fn (SecurityNotice $notice): bool => $notice->event === SecurityEvent::NewDeviceSignIn
            && $notice->device === 'Chrome on Windows'
            && $notice->ip === '127.0.0.1',
    );
});

it('quietly refreshes a device it already knows', function (): void {
    Notification::fake();

    $learner = User::factory()->create([
        'email' => 'known@example.com',
        'password' => 'secret-password',
    ]);

    $token = Str::random(40);

    $device = KnownDevice::query()->create([
        'user_id' => $learner->id,
        'token_hash' => hash('sha256', $token),
        'user_agent' => 'Old agent',
        'ip_address' => '192.0.2.10',
        'last_seen_at' => now()->subDay(),
    ]);

    asGuest();

    $this->withCookie(KnownDeviceCookie::NAME, $token)
        ->withHeader('User-Agent', 'Mozilla/5.0 (X11; Linux x86_64; rv:120.0) Gecko/20100101 Firefox/120.0')
        ->post(route('login.store'), [
            'email' => 'known@example.com',
            'password' => 'secret-password',
        ])
        ->assertRedirect(route('home'))
        ->assertCookieMissing(KnownDeviceCookie::NAME);

    expect(KnownDevice::query()->where('user_id', $learner->id)->count())->toBe(1);

    $device->refresh();

    expect($device->user_agent)->toContain('Firefox')
        ->and($device->ip_address)->toBe('127.0.0.1')
        ->and($device->last_seen_at->greaterThan(now()->subMinute()))->toBeTrue();

    Notification::assertNothingSent();
});

it('keeps device rows inside the account that signed in', function (): void {
    Notification::fake();

    $first = User::factory()->create([
        'email' => 'first@example.com',
        'password' => 'secret-password',
    ]);
    $second = User::factory()->create([
        'email' => 'second@example.com',
        'password' => 'secret-password',
    ]);

    $token = Str::random(40);

    KnownDevice::query()->create([
        'user_id' => $first->id,
        'token_hash' => hash('sha256', $token),
        'user_agent' => 'First device',
        'ip_address' => '192.0.2.10',
        'last_seen_at' => now(),
    ]);

    asGuest();

    $this->withCookie(KnownDeviceCookie::NAME, $token)
        ->post(route('login.store'), [
            'email' => 'second@example.com',
            'password' => 'secret-password',
        ])
        ->assertRedirect(route('home'))
        ->assertCookie(KnownDeviceCookie::NAME);

    expect(KnownDevice::query()->where('user_id', $first->id)->count())->toBe(1)
        ->and(KnownDevice::query()->where('user_id', $second->id)->count())->toBe(1);

    Notification::assertSentTo($second, SecurityNotice::class);
    Notification::assertNotSentTo($first, SecurityNotice::class);
});
