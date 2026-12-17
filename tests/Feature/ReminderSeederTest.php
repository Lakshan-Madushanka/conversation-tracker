<?php

declare(strict_types=1);

use App\Enums\ReminderDeliveryKind;
use App\Enums\ReminderDeliveryStatus;
use App\Enums\Weekday;
use App\Models\CustomReview;
use App\Models\CustomReviewAttempt;
use App\Models\PracticeFeedbackEntry;
use App\Models\PracticeQuestion;
use App\Models\PracticeSession;
use App\Models\Rating;
use App\Models\ReminderDelivery;
use App\Models\Review;
use App\Models\Setting;
use App\Models\User;
use App\Notifications\PracticeReminder;
use App\Queries\ReminderPreferenceStatus;
use App\Support\CurrentLearner;
use App\Support\ReminderMessages;
use Carbon\CarbonImmutable;
use Database\Seeders\ReminderSeeder;
use Illuminate\Support\Facades\Notification;

/**
 * A fixture account by its stable email.
 */
function reminderDemo(string $email): User
{
    return User::query()->where('email', $email)->sole();
}

it('seeds local scenarios for sent, combined, suppressed and retried reminders', function (): void {
    Notification::fake();
    $this->travelTo(CarbonImmutable::parse('2026-12-17 20:00:00', 'UTC'));
    app()['env'] = 'local';

    $this->seed(ReminderSeeder::class);

    $before = [
        PracticeSession::query()->count(),
        PracticeQuestion::query()->count(),
        PracticeFeedbackEntry::query()->count(),
        Review::query()->count(),
        Rating::query()->count(),
        CustomReview::query()->count(),
        CustomReviewAttempt::query()->count(),
    ];

    $this->artisan('reminders:send')->assertSuccessful();

    $firstMessage = ReminderMessages::next(null)['key'];
    $secondMessage = ReminderMessages::next($firstMessage)['key'];

    Notification::assertCount(11);

    foreach ([
        'reminder-due@example.com',
        'reminder-combined@example.com',
        'reminder-rotation@example.com',
        'reminder-missed-practice@example.com',
        'reminder-missed-review@example.com',
        'reminder-custom-attempt@example.com',
        'reminder-returned@example.com',
        'reminder-unselected@example.com',
        'reminder-colombo@example.com',
        'reminder-retry@example.com',
        'reminder-stale-pending@example.com',
    ] as $email) {
        Notification::assertSentTo(reminderDemo($email), PracticeReminder::class);
    }

    foreach ([
        'reminder-not-due@example.com',
        'reminder-disabled@example.com',
        'reminder-nothing-saved@example.com',
        'reminder-nothing-due@example.com',
        'reminder-done-today@example.com',
        'reminder-free@example.com',
        'reminder-suspended@example.com',
        'reminder-deleting@example.com',
        'reminder-trial-ended@example.com',
        'reminder-already-sent@example.com',
        'reminder-pending@example.com',
        'reminder-exhausted@example.com',
    ] as $email) {
        Notification::assertNotSentTo(reminderDemo($email), PracticeReminder::class);
    }

    $due = ReminderDelivery::query()->where('user_id', reminderDemo('reminder-due@example.com')->id)->sole();

    expect($due->local_date)->toBe('2026-12-17')
        ->and($due->kind)->toBe(ReminderDeliveryKind::Reminder)
        ->and($due->missed_date)->toBeNull()
        ->and($due->message_key)->toBeNull()
        ->and($due->status)->toBe(ReminderDeliveryStatus::Sent);

    $combined = ReminderDelivery::query()->where('user_id', reminderDemo('reminder-combined@example.com')->id)->sole();

    expect($combined->local_date)->toBe('2026-12-17')
        ->and($combined->kind)->toBe(ReminderDeliveryKind::Combined)
        ->and($combined->missed_date)->toBe('2026-12-16')
        ->and($combined->message_key)->toBe($firstMessage);

    $rotation = ReminderDelivery::query()
        ->where('user_id', reminderDemo('reminder-rotation@example.com')->id)
        ->where('local_date', '2026-12-17')
        ->sole();

    expect($rotation->kind)->toBe(ReminderDeliveryKind::Combined)
        ->and($rotation->missed_date)->toBe('2026-12-16')
        ->and($rotation->message_key)->toBe($secondMessage)
        ->and($secondMessage)->not->toBe($firstMessage);

    expect(ReminderDelivery::query()->where('user_id', reminderDemo('reminder-missed-practice@example.com')->id)->sole())
        ->kind->toBe(ReminderDeliveryKind::Reminder)
        ->missed_date->toBeNull()
        ->and(ReminderDelivery::query()->where('user_id', reminderDemo('reminder-missed-review@example.com')->id)->sole())
        ->kind->toBe(ReminderDeliveryKind::Reminder)
        ->missed_date->toBeNull()
        ->and(ReminderDelivery::query()->where('user_id', reminderDemo('reminder-custom-attempt@example.com')->id)->sole())
        ->kind->toBe(ReminderDeliveryKind::Combined)
        ->missed_date->toBe('2026-12-16')
        ->and(ReminderDelivery::query()->where('user_id', reminderDemo('reminder-returned@example.com')->id)->sole())
        ->kind->toBe(ReminderDeliveryKind::Reminder)
        ->missed_date->toBeNull()
        ->and(ReminderDelivery::query()->where('user_id', reminderDemo('reminder-unselected@example.com')->id)->sole())
        ->kind->toBe(ReminderDeliveryKind::Reminder)
        ->missed_date->toBeNull();

    // Colombo is already on the next local day while UTC learners are still on the 17th.
    expect(ReminderDelivery::query()->where('user_id', reminderDemo('reminder-colombo@example.com')->id)->sole())
        ->local_date->toBe('2026-12-18')
        ->kind->toBe(ReminderDeliveryKind::Reminder);

    $retry = ReminderDelivery::query()->where('user_id', reminderDemo('reminder-retry@example.com')->id)->sole();

    expect($retry->status)->toBe(ReminderDeliveryStatus::Sent)
        ->and($retry->attempts)->toBe(2)
        ->and($retry->kind)->toBe(ReminderDeliveryKind::Combined)
        ->and($retry->missed_date)->toBe('2026-12-16')
        ->and($retry->message_key)->toBe($firstMessage)
        ->and($retry->last_error)->toBeNull();

    $stale = ReminderDelivery::query()->where('user_id', reminderDemo('reminder-stale-pending@example.com')->id)->sole();

    expect($stale->status)->toBe(ReminderDeliveryStatus::Sent)
        ->and($stale->attempts)->toBe(1)
        ->and($stale->kind)->toBe(ReminderDeliveryKind::Reminder);

    expect(ReminderDelivery::query()->where('user_id', reminderDemo('reminder-already-sent@example.com')->id)->sole())
        ->status->toBe(ReminderDeliveryStatus::Sent)
        ->attempts->toBe(1)
        ->and(ReminderDelivery::query()->where('user_id', reminderDemo('reminder-pending@example.com')->id)->sole())
        ->status->toBe(ReminderDeliveryStatus::Pending)
        ->attempts->toBe(0)
        ->and(ReminderDelivery::query()->where('user_id', reminderDemo('reminder-exhausted@example.com')->id)->sole())
        ->status->toBe(ReminderDeliveryStatus::Failed)
        ->attempts->toBe(ReminderDelivery::MAX_ATTEMPTS);

    foreach ([
        'reminder-not-due@example.com',
        'reminder-disabled@example.com',
        'reminder-nothing-saved@example.com',
        'reminder-nothing-due@example.com',
        'reminder-done-today@example.com',
        'reminder-free@example.com',
        'reminder-suspended@example.com',
        'reminder-deleting@example.com',
        'reminder-trial-ended@example.com',
    ] as $email) {
        expect(ReminderDelivery::query()->where('user_id', reminderDemo($email)->id)->exists())->toBeFalse();
    }

    // Seeding and delivering reminders touch only preference and delivery rows.
    expect([
        PracticeSession::query()->count(),
        PracticeQuestion::query()->count(),
        PracticeFeedbackEntry::query()->count(),
        Review::query()->count(),
        Rating::query()->count(),
        CustomReview::query()->count(),
        CustomReviewAttempt::query()->count(),
    ])->toBe($before);
});

it('seeds every preference, eligibility and delivery edge state', function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-12-17 20:00:00', 'UTC'));
    app()['env'] = 'local';

    $this->seed(ReminderSeeder::class);

    $disabled = reminderDemo('reminder-disabled@example.com');

    expect(CurrentLearner::runAs($disabled, fn (): array => app(ReminderPreferenceStatus::class)->current()))
        ->toBe([
            'enabled' => false,
            'time' => '18:30',
            'days' => [1, 3, 5],
            'timezone' => 'Asia/Colombo',
        ]);

    $unselected = reminderDemo('reminder-unselected@example.com');

    expect(CurrentLearner::runAs($unselected, fn (): array => app(ReminderPreferenceStatus::class)->current())['days'])
        ->toBe([Weekday::from(CarbonImmutable::now('UTC')->dayOfWeekIso)->value]);

    $colombo = reminderDemo('reminder-colombo@example.com');

    expect(CurrentLearner::runAs($colombo, fn (): array => app(ReminderPreferenceStatus::class)->current()))
        ->enabled->toBeTrue()
        ->timezone->toBe('Asia/Colombo');

    expect(reminderDemo('reminder-due@example.com')->canReceivePracticeReminders())->toBeTrue()
        ->and(reminderDemo('reminder-free@example.com')->canReceivePracticeReminders())->toBeFalse()
        ->and(reminderDemo('reminder-suspended@example.com')->canReceivePracticeReminders())->toBeFalse()
        ->and(reminderDemo('reminder-deleting@example.com')->canReceivePracticeReminders())->toBeFalse()
        ->and(reminderDemo('reminder-trial-ended@example.com')->canReceivePracticeReminders())->toBeFalse();

    expect(ReminderDelivery::query()->where('user_id', reminderDemo('reminder-rotation@example.com')->id)->sole())
        ->local_date->toBe('2026-12-14')
        ->missed_date->toBe('2026-12-13')
        ->status->toBe(ReminderDeliveryStatus::Sent)
        ->message_key->toBe(ReminderMessages::next(null)['key']);

    expect(ReminderDelivery::query()->where('user_id', reminderDemo('reminder-pending@example.com')->id)->sole())
        ->status->toBe(ReminderDeliveryStatus::Pending)
        ->and(ReminderDelivery::query()->where('user_id', reminderDemo('reminder-exhausted@example.com')->id)->sole())
        ->last_error->toBe('Seeded example exhaustion.');
});

it('seeds the reminder scenarios only once', function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-12-17 20:00:00', 'UTC'));
    app()['env'] = 'local';

    $this->seed(ReminderSeeder::class);

    $counts = [
        User::query()->count(),
        Setting::query()->count(),
        ReminderDelivery::query()->count(),
        PracticeSession::query()->count(),
        Review::query()->count(),
        Rating::query()->count(),
        CustomReview::query()->count(),
        CustomReviewAttempt::query()->count(),
    ];

    $this->seed(ReminderSeeder::class);

    expect([
        User::query()->count(),
        Setting::query()->count(),
        ReminderDelivery::query()->count(),
        PracticeSession::query()->count(),
        Review::query()->count(),
        Rating::query()->count(),
        CustomReview::query()->count(),
        CustomReviewAttempt::query()->count(),
    ])->toBe($counts);
});

it('leaves the database alone outside a local install', function (): void {
    app()['env'] = 'production';

    $this->artisan('db:seed', [
        '--class' => ReminderSeeder::class,
        '--force' => true,
    ])->assertExitCode(0);

    expect(User::query()->where('email', 'like', 'reminder-%@example.com')->count())->toBe(0)
        ->and(Setting::query()->count())->toBe(0)
        ->and(ReminderDelivery::query()->count())->toBe(0);
});
