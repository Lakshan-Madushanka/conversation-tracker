<?php

declare(strict_types=1);

use App\Enums\ReminderDeliveryKind;
use App\Enums\ReminderDeliveryStatus;
use App\Models\ReminderDelivery;
use App\Models\Setting;
use App\Models\User;
use App\Notifications\PracticeReminder;
use App\Support\CurrentLearner;
use App\Support\ReminderPreference;
use Carbon\CarbonImmutable;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Contracts\Mail\Mailer;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;

/**
 * @param  array<string, string>  $overrides
 */
function enableReminder(User $learner, array $overrides = []): void
{
    $values = array_merge([
        ReminderPreference::ENABLED_KEY => '1',
        ReminderPreference::TIME_KEY => '09:00',
        ReminderPreference::DAYS_KEY => '1,2,3,4,5,6,7',
        ReminderPreference::TIMEZONE_KEY => 'UTC',
    ], $overrides);

    CurrentLearner::runAs($learner, function () use ($values): void {
        foreach ($values as $key => $value) {
            Setting::query()->create(['key' => $key, 'value' => $value]);
        }
    });
}

it('sends one mail-only reminder when the chosen local time arrives', function (): void {
    Notification::fake();
    $this->travelTo(CarbonImmutable::parse('2026-12-17 09:00:00', 'UTC'));

    $learner = User::factory()->premium()->create();
    enableReminder($learner);

    $this->artisan('reminders:send')->assertSuccessful();

    Notification::assertSentTo(
        $learner,
        PracticeReminder::class,
        fn (PracticeReminder $notification): bool => $notification->kind === ReminderDeliveryKind::Reminder
            && $notification->via($learner) === ['mail'],
    );
    Notification::assertCount(1);

    $delivery = ReminderDelivery::query()->where('user_id', $learner->id)->sole();

    expect($delivery->local_date)->toBe('2026-12-17')
        ->and($delivery->slot_key)->toBe('2026-12-17 09:00')
        ->and($delivery->kind)->toBe(ReminderDeliveryKind::Reminder)
        ->and($delivery->status)->toBe(ReminderDeliveryStatus::Sent)
        ->and($delivery->attempts)->toBe(1)
        ->and($delivery->sent_at)->not->toBeNull()
        ->and($delivery->last_error)->toBeNull()
        ->and($learner->notifications()->count())->toBe(0);
});

it('waits until the chosen local time before sending', function (): void {
    Notification::fake();

    $learner = User::factory()->premium()->create();
    enableReminder($learner);

    $this->travelTo(CarbonImmutable::parse('2026-12-17 08:59:00', 'UTC'));
    $this->artisan('reminders:send')->assertSuccessful();

    Notification::assertNothingSent();
    expect(ReminderDelivery::query()->count())->toBe(0);

    $this->travelTo(CarbonImmutable::parse('2026-12-17 09:00:00', 'UTC'));
    $this->artisan('reminders:send')->assertSuccessful();

    Notification::assertSentToTimes($learner, PracticeReminder::class, 1);
});

it('catches up once later the same local day instead of skipping the day', function (): void {
    Notification::fake();
    $this->travelTo(CarbonImmutable::parse('2026-12-17 15:45:00', 'UTC'));

    $learner = User::factory()->premium()->create();
    enableReminder($learner);

    $this->artisan('reminders:send')->assertSuccessful();

    Notification::assertSentToTimes($learner, PracticeReminder::class, 1);
    expect(ReminderDelivery::query()->where('user_id', $learner->id)->value('local_date'))
        ->toBe('2026-12-17');
});

it('sends nothing when reminders are off or the local weekday is not selected', function (): void {
    Notification::fake();
    $this->travelTo(CarbonImmutable::parse('2026-12-17 09:00:00', 'UTC'));

    $off = User::factory()->premium()->create();
    enableReminder($off, [ReminderPreference::ENABLED_KEY => '0']);

    $unselected = User::factory()->premium()->create();
    enableReminder($unselected, [ReminderPreference::DAYS_KEY => '1,3,5']);

    $this->artisan('reminders:send')->assertSuccessful();

    Notification::assertNothingSent();
    expect(ReminderDelivery::query()->count())->toBe(0);
});

it('sends at most once per local day across repeated evaluations and time changes', function (): void {
    Notification::fake();
    $this->travelTo(CarbonImmutable::parse('2026-12-17 09:00:00', 'UTC'));

    $learner = User::factory()->premium()->create();
    enableReminder($learner);

    $this->artisan('reminders:send')->assertSuccessful();

    $this->travelTo(CarbonImmutable::parse('2026-12-17 12:00:00', 'UTC'));
    $this->artisan('reminders:send')->assertSuccessful();

    CurrentLearner::runAs($learner, function (): void {
        Setting::query()
            ->where('key', ReminderPreference::TIME_KEY)
            ->update(['value' => '20:00']);
    });

    $this->travelTo(CarbonImmutable::parse('2026-12-17 20:00:00', 'UTC'));
    $this->artisan('reminders:send')->assertSuccessful();

    Notification::assertSentToTimes($learner, PracticeReminder::class, 1);
    expect(ReminderDelivery::query()->where('user_id', $learner->id)->count())->toBe(1);

    $this->travelTo(CarbonImmutable::parse('2026-12-18 20:00:00', 'UTC'));
    $this->artisan('reminders:send')->assertSuccessful();

    Notification::assertSentToTimes($learner, PracticeReminder::class, 2);
    expect(ReminderDelivery::query()->where('user_id', $learner->id)->orderBy('local_date')->pluck('local_date')->all())
        ->toBe(['2026-12-17', '2026-12-18']);
});

it('evaluates each learner on their own clock and local day', function (): void {
    Notification::fake();

    $colombo = User::factory()->premium()->create();
    enableReminder($colombo, [
        ReminderPreference::TIMEZONE_KEY => 'Asia/Colombo',
        ReminderPreference::TIME_KEY => '09:00',
    ]);

    // Only Thursday is selected for New York, where 03:30 UTC is still Wednesday.
    $newYork = User::factory()->premium()->create();
    enableReminder($newYork, [
        ReminderPreference::TIMEZONE_KEY => 'America/New_York',
        ReminderPreference::TIME_KEY => '09:00',
        ReminderPreference::DAYS_KEY => '4',
    ]);

    // 03:30 UTC is 09:00 on Thursday in Colombo and 22:30 on Wednesday in New York.
    $this->travelTo(CarbonImmutable::parse('2026-12-17 03:30:00', 'UTC'));
    $this->artisan('reminders:send')->assertSuccessful();

    Notification::assertSentToTimes($colombo, PracticeReminder::class, 1);
    Notification::assertNotSentTo($newYork, PracticeReminder::class);
    expect(ReminderDelivery::query()->where('user_id', $colombo->id)->value('local_date'))
        ->toBe('2026-12-17');

    // 14:00 UTC is 09:00 in New York and 19:30 in Colombo the same day.
    $this->travelTo(CarbonImmutable::parse('2026-12-17 14:00:00', 'UTC'));
    $this->artisan('reminders:send')->assertSuccessful();

    Notification::assertSentToTimes($colombo, PracticeReminder::class, 1);
    Notification::assertSentToTimes($newYork, PracticeReminder::class, 1);
    expect(ReminderDelivery::query()->where('user_id', $newYork->id)->value('local_date'))
        ->toBe('2026-12-17');
});

it('stores the learner-local date even when the server is on the next day', function (): void {
    Notification::fake();

    $learner = User::factory()->premium()->create();
    enableReminder($learner, [
        ReminderPreference::TIMEZONE_KEY => 'America/Los_Angeles',
        ReminderPreference::TIME_KEY => '21:00',
    ]);

    // 05:00 UTC on the 18th is 21:00 on the 17th in Los Angeles.
    $this->travelTo(CarbonImmutable::parse('2026-12-18 05:00:00', 'UTC'));
    $this->artisan('reminders:send')->assertSuccessful();

    Notification::assertSentToTimes($learner, PracticeReminder::class, 1);
    expect(ReminderDelivery::query()->where('user_id', $learner->id)->sole())
        ->local_date->toBe('2026-12-17')
        ->slot_key->toBe('2026-12-17 21:00');
});

it('respects the selected weekday across midnight', function (): void {
    Notification::fake();

    $learner = User::factory()->premium()->create();
    enableReminder($learner, [
        ReminderPreference::TIME_KEY => '00:00',
        ReminderPreference::DAYS_KEY => '1',
    ]);

    $this->travelTo(CarbonImmutable::parse('2026-12-20 23:59:00', 'UTC'));
    $this->artisan('reminders:send')->assertSuccessful();
    Notification::assertNothingSent();

    $this->travelTo(CarbonImmutable::parse('2026-12-21 00:00:00', 'UTC'));
    $this->artisan('reminders:send')->assertSuccessful();

    Notification::assertSentToTimes($learner, PracticeReminder::class, 1);
    expect(ReminderDelivery::query()->where('user_id', $learner->id)->value('local_date'))
        ->toBe('2026-12-21');
});

it('leaves suspended and deletion-pending accounts alone', function (): void {
    Notification::fake();
    $this->travelTo(CarbonImmutable::parse('2026-12-17 09:00:00', 'UTC'));

    $suspended = User::factory()->premium()->suspended()->create();
    enableReminder($suspended);

    $pendingDeletion = User::factory()->premium()->pendingDeletion()->create();
    enableReminder($pendingDeletion);

    $this->artisan('reminders:send')->assertSuccessful();

    Notification::assertNothingSent();
    expect(ReminderDelivery::query()->count())->toBe(0);
});

it('records a failed delivery and logs it without marking the day sent', function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-12-17 09:00:00', 'UTC'));
    Log::spy();

    $failingMailer = Mockery::mock(Mailer::class);
    $failingMailer->shouldReceive('send')->andThrow(new RuntimeException('smtp down'));
    Mail::shouldReceive('mailer')->andReturn($failingMailer);

    $learner = User::factory()->premium()->create();
    enableReminder($learner);

    $this->artisan('reminders:send')->assertSuccessful();

    $delivery = ReminderDelivery::query()->where('user_id', $learner->id)->sole();

    expect($delivery->status)->toBe(ReminderDeliveryStatus::Failed)
        ->and($delivery->attempts)->toBe(1)
        ->and($delivery->last_error)->toBe('smtp down')
        ->and($delivery->sent_at)->toBeNull();

    Log::shouldHaveReceived('warning')
        ->withArgs(fn (string $message, array $context): bool => $message === 'Practice reminder delivery failed.'
            && $context['user_id'] === $learner->id
            && $context['local_date'] === '2026-12-17'
            && $context['attempts'] === 1);
});

it('retries the same row after a failure and records the recovery', function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-12-17 09:00:00', 'UTC'));
    Log::spy();

    $failingMailer = Mockery::mock(Mailer::class);
    $failingMailer->shouldReceive('send')->andThrow(new RuntimeException('smtp down'));
    Mail::shouldReceive('mailer')->andReturn($failingMailer);

    $learner = User::factory()->premium()->create();
    enableReminder($learner);

    $this->artisan('reminders:send')->assertSuccessful();

    Notification::fake();
    $this->travelTo(CarbonImmutable::parse('2026-12-17 09:05:00', 'UTC'));
    $this->artisan('reminders:send')->assertSuccessful();

    Notification::assertSentToTimes($learner, PracticeReminder::class, 1);

    $delivery = ReminderDelivery::query()->where('user_id', $learner->id)->sole();

    expect($delivery->status)->toBe(ReminderDeliveryStatus::Sent)
        ->and($delivery->attempts)->toBe(2)
        ->and($delivery->last_error)->toBeNull()
        ->and($delivery->sent_at)->not->toBeNull();
});

it('stops retrying after the attempt limit so a broken inbox is not hammered', function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-12-17 09:00:00', 'UTC'));
    Log::spy();

    $failingMailer = Mockery::mock(Mailer::class);
    $failingMailer->shouldReceive('send')->andThrow(new RuntimeException('smtp down'));
    Mail::shouldReceive('mailer')->andReturn($failingMailer);

    $learner = User::factory()->premium()->create();
    enableReminder($learner);

    foreach ([0, 5, 10, 15] as $minutes) {
        $this->travelTo(CarbonImmutable::parse('2026-12-17 09:00:00', 'UTC')->addMinutes($minutes));
        $this->artisan('reminders:send')->assertSuccessful();
    }

    $delivery = ReminderDelivery::query()->where('user_id', $learner->id)->sole();

    expect($delivery->status)->toBe(ReminderDeliveryStatus::Failed)
        ->and($delivery->attempts)->toBe(ReminderDelivery::MAX_ATTEMPTS);

    Notification::fake();
    $this->artisan('reminders:send')->assertSuccessful();
    Notification::assertNothingSent();
});

it('skips a recent pending delivery and resumes a stale one', function (): void {
    Notification::fake();
    $this->travelTo(CarbonImmutable::parse('2026-12-17 09:00:00', 'UTC'));

    $learner = User::factory()->premium()->create();
    enableReminder($learner);

    $delivery = ReminderDelivery::query()->create([
        'user_id' => $learner->id,
        'local_date' => '2026-12-17',
        'slot_key' => '2026-12-17 09:00',
        'kind' => ReminderDeliveryKind::Reminder,
        'status' => ReminderDeliveryStatus::Pending,
        'attempts' => 0,
    ]);

    $this->artisan('reminders:send')->assertSuccessful();
    Notification::assertNothingSent();

    $this->travelTo(CarbonImmutable::parse('2026-12-17 09:06:00', 'UTC'));
    $this->artisan('reminders:send')->assertSuccessful();

    Notification::assertSentToTimes($learner, PracticeReminder::class, 1);
    expect($delivery->refresh()->status)->toBe(ReminderDeliveryStatus::Sent)
        ->and($delivery->attempts)->toBe(1);
});

it('registers the reminder evaluator on the schedule every minute', function (): void {
    $event = collect(app(Schedule::class)->events())
        ->first(fn (object $event): bool => str_contains((string) $event->command, 'reminders:send'));

    expect($event)->not->toBeNull()
        ->and($event->expression)->toBe('* * * * *')
        ->and($event->withoutOverlapping)->toBeTrue();
});
