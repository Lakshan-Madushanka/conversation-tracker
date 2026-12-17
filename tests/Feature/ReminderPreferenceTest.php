<?php

declare(strict_types=1);

use App\Models\PracticeSession;
use App\Models\Review;
use App\Models\Setting;
use App\Models\User;
use App\Support\AvatarPreference;
use App\Support\ReadAloudPreference;
use App\Support\ReminderPreference;
use Inertia\Testing\AssertableInertia as Assert;

function reminderPayload(array $overrides = []): array
{
    return array_merge([
        'enabled' => true,
        'time' => '18:30',
        'days' => [1, 3, 5],
        'timezone' => 'Asia/Colombo',
    ], $overrides);
}

it('starts with reminders off, at 08:00, on every day', function (): void {
    $this->get(route('settings.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page): Assert => $page
            ->component('settings/Preferences')
            ->where('reminder.enabled', false)
            ->where('reminder.time', '08:00')
            ->where('reminder.days', [1, 2, 3, 4, 5, 6, 7])
            ->where('reminder.timezone', 'UTC')
        );
});

it('stores the reminder choices as its own preference rows', function (): void {
    $this->from(route('settings.index'))
        ->patch(route('settings.reminders.update'), reminderPayload())
        ->assertRedirect(route('settings.index'))
        ->assertSessionHasNoErrors();

    expect(Setting::query()->count())->toBe(4)
        ->and(Setting::query()->where('key', ReminderPreference::ENABLED_KEY)->value('value'))->toBe('1')
        ->and(Setting::query()->where('key', ReminderPreference::TIME_KEY)->value('value'))->toBe('18:30')
        ->and(Setting::query()->where('key', ReminderPreference::DAYS_KEY)->value('value'))->toBe('1,3,5')
        ->and(Setting::query()->where('key', ReminderPreference::TIMEZONE_KEY)->value('value'))->toBe('Asia/Colombo');
});

it('loads the saved reminder choices again for the same learner', function (): void {
    $this->patch(route('settings.reminders.update'), reminderPayload());

    $this->get(route('settings.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page): Assert => $page
            ->where('reminder.enabled', true)
            ->where('reminder.time', '18:30')
            ->where('reminder.days', [1, 3, 5])
            ->where('reminder.timezone', 'Asia/Colombo')
        );

    $this->get(route('home'))
        ->assertOk()
        ->assertInertia(fn (Assert $page): Assert => $page
            ->where('reminder.enabled', true)
            ->where('reminder.time', '18:30')
            ->where('reminder.days', [1, 3, 5])
        );
});

it('stores reminders off while keeping the chosen time and days', function (): void {
    $this->from(route('settings.index'))
        ->patch(route('settings.reminders.update'), reminderPayload(['enabled' => false]))
        ->assertRedirect(route('settings.index'))
        ->assertSessionHasNoErrors();

    $this->get(route('settings.index'))
        ->assertInertia(fn (Assert $page): Assert => $page
            ->where('reminder.enabled', false)
            ->where('reminder.time', '18:30')
            ->where('reminder.days', [1, 3, 5])
        );
});

it('allows no selected day only while reminders are off', function (): void {
    $this->from(route('settings.index'))
        ->patch(route('settings.reminders.update'), reminderPayload([
            'enabled' => false,
            'days' => [],
        ]))
        ->assertRedirect(route('settings.index'))
        ->assertSessionHasNoErrors();

    $this->get(route('settings.index'))
        ->assertInertia(fn (Assert $page): Assert => $page
            ->where('reminder.enabled', false)
            ->where('reminder.days', [])
        );
});

it('refuses an enabled reminder with no selected day', function (): void {
    $this->from(route('settings.index'))
        ->patch(route('settings.reminders.update'), reminderPayload(['days' => []]))
        ->assertRedirect(route('settings.index'))
        ->assertSessionHasErrors('days');

    expect(Setting::query()->count())->toBe(0)
        ->and(session('errors')->first('days'))->toBe('Choose at least one day for your reminder.');
});

it('rejects invalid reminder input without storing anything', function (string $field, mixed $value, string $errorKey): void {
    $this->from(route('settings.index'))
        ->patch(route('settings.reminders.update'), reminderPayload([$field => $value]))
        ->assertRedirect(route('settings.index'))
        ->assertSessionHasErrors($errorKey);

    expect(Setting::query()->count())->toBe(0);
})->with([
    'malformed time' => ['time', '8pm', 'time'],
    'missing minutes' => ['time', '08', 'time'],
    'hour out of range' => ['time', '24:00', 'time'],
    'minute out of range' => ['time', '08:60', 'time'],
    'unknown weekday' => ['days', [0, 8], 'days.0'],
    'non-numeric weekday' => ['days', ['Monday'], 'days.0'],
    'duplicate weekday' => ['days', [1, 1], 'days.0'],
    'unknown timezone' => ['timezone', 'Mars/Olympus', 'timezone'],
    'missing enabled flag' => ['enabled', null, 'enabled'],
]);

it('rejects a non-boolean enabled flag', function (): void {
    $this->patch(route('settings.reminders.update'), reminderPayload(['enabled' => 'maybe']))
        ->assertSessionHasErrors('enabled');

    expect(Setting::query()->count())->toBe(0);
});

it('leaves another learner’s reminder choices untouched', function (): void {
    $first = User::factory()->premium()->create();
    $second = User::factory()->premium()->create();

    $this->actingAs($first)->patch(route('settings.reminders.update'), reminderPayload());
    $this->actingAs($second)->patch(route('settings.reminders.update'), reminderPayload([
        'enabled' => false,
        'time' => '07:15',
        'days' => [2, 4],
        'timezone' => 'Europe/London',
    ]));

    $stored = Setting::query()
        ->where('user_id', $first->id)
        ->pluck('value', 'key')
        ->sortKeys()
        ->all();

    expect($stored)->toBe([
        ReminderPreference::DAYS_KEY => '1,3,5',
        ReminderPreference::ENABLED_KEY => '1',
        ReminderPreference::TIME_KEY => '18:30',
        ReminderPreference::TIMEZONE_KEY => 'Asia/Colombo',
    ]);

    $this->actingAs($first)
        ->get(route('settings.index'))
        ->assertInertia(fn (Assert $page): Assert => $page
            ->where('reminder.enabled', true)
            ->where('reminder.time', '18:30')
            ->where('reminder.days', [1, 3, 5])
            ->where('reminder.timezone', 'Asia/Colombo')
        );
});

it('touches no other preference or study data when saving reminders', function (): void {
    Setting::query()->create(['key' => ReadAloudPreference::VOICE_KEY, 'value' => 'en-gb-international']);
    Setting::query()->create(['key' => ReadAloudPreference::RATE_KEY, 'value' => '1.25']);
    Setting::query()->create(['key' => AvatarPreference::STYLE_KEY, 'value' => 'anime']);

    $sessions = PracticeSession::query()->count();
    $reviews = Review::query()->count();

    $this->patch(route('settings.reminders.update'), reminderPayload())
        ->assertSessionHasNoErrors();

    expect(Setting::query()->count())->toBe(7)
        ->and(Setting::query()->where('key', ReadAloudPreference::VOICE_KEY)->value('value'))->toBe('en-gb-international')
        ->and(Setting::query()->where('key', ReadAloudPreference::RATE_KEY)->value('value'))->toBe('1.25')
        ->and(Setting::query()->where('key', AvatarPreference::STYLE_KEY)->value('value'))->toBe('anime')
        ->and(PracticeSession::query()->count())->toBe($sessions)
        ->and(Review::query()->count())->toBe($reviews);
});

it('redirects a guest away from saving reminders', function (): void {
    asGuest();

    $this->from(route('settings.index'))
        ->patch(route('settings.reminders.update'), reminderPayload())
        ->assertRedirect(route('login'));

    expect(Setting::query()->count())->toBe(0);
});

it('falls back to safe defaults when stored reminder values are unreadable', function (): void {
    Setting::query()->create(['key' => ReminderPreference::ENABLED_KEY, 'value' => 'sometimes']);
    Setting::query()->create(['key' => ReminderPreference::TIME_KEY, 'value' => '25:99']);
    Setting::query()->create(['key' => ReminderPreference::DAYS_KEY, 'value' => '0,9']);
    Setting::query()->create(['key' => ReminderPreference::TIMEZONE_KEY, 'value' => 'Not/AZone']);

    $this->get(route('settings.index'))
        ->assertInertia(fn (Assert $page): Assert => $page
            ->where('reminder.enabled', false)
            ->where('reminder.time', '08:00')
            ->where('reminder.days', [1, 2, 3, 4, 5, 6, 7])
            ->where('reminder.timezone', 'UTC')
        );
});
