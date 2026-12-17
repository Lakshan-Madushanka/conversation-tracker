<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Actions\Reviews\RecordRating;
use App\Actions\Settings\UpdateReminderPreference;
use App\Enums\FeedbackType;
use App\Enums\ReminderDeliveryKind;
use App\Enums\ReminderDeliveryStatus;
use App\Enums\ReviewRating;
use App\Enums\Weekday;
use App\Models\CustomReview;
use App\Models\CustomReviewAttempt;
use App\Models\PracticeFeedbackEntry;
use App\Models\PracticeQuestion;
use App\Models\PracticeSession;
use App\Models\ReminderDelivery;
use App\Models\Review;
use App\Models\Setting;
use App\Models\Topic;
use App\Models\User;
use App\Support\CurrentLearner;
use App\Support\ReminderMessages;
use App\Support\ReminderPreference;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Local accounts that exercise every F9 Reminders path by hand.
 *
 * Each fixture account has a known email and the shared password "password".
 * Accounts that should be due use a slot just before the seeding moment (or
 * just after for the not-due case), so running `php artisan reminders:send`
 * straight away produces ordinary reminders, combined missed-day follow-ups,
 * retries and skips without changing the clock. Self-contained scenario data
 * is only seeded once, so a second run keeps the same counts.
 */
class ReminderSeeder extends Seeder
{
    private const string TOPIC = 'Reminder showcase';

    private const string CUSTOM_REVIEW = 'Reminder showcase set';

    private const string DUE_EMAIL = 'reminder-due@example.com';

    private const string COMBINED_EMAIL = 'reminder-combined@example.com';

    private const string ROTATION_EMAIL = 'reminder-rotation@example.com';

    private const string MISSED_PRACTICE_EMAIL = 'reminder-missed-practice@example.com';

    private const string MISSED_REVIEW_EMAIL = 'reminder-missed-review@example.com';

    private const string CUSTOM_ATTEMPT_EMAIL = 'reminder-custom-attempt@example.com';

    private const string RETURNED_EMAIL = 'reminder-returned@example.com';

    private const string UNSELECTED_EMAIL = 'reminder-unselected@example.com';

    private const string NOT_DUE_EMAIL = 'reminder-not-due@example.com';

    private const string DISABLED_EMAIL = 'reminder-disabled@example.com';

    private const string NOTHING_SAVED_EMAIL = 'reminder-nothing-saved@example.com';

    private const string NOTHING_DUE_EMAIL = 'reminder-nothing-due@example.com';

    private const string DONE_TODAY_EMAIL = 'reminder-done-today@example.com';

    private const string FREE_EMAIL = 'reminder-free@example.com';

    private const string SUSPENDED_EMAIL = 'reminder-suspended@example.com';

    private const string DELETING_EMAIL = 'reminder-deleting@example.com';

    private const string TRIAL_ENDED_EMAIL = 'reminder-trial-ended@example.com';

    private const string ALREADY_SENT_EMAIL = 'reminder-already-sent@example.com';

    private const string RETRY_EMAIL = 'reminder-retry@example.com';

    private const string PENDING_EMAIL = 'reminder-pending@example.com';

    private const string STALE_PENDING_EMAIL = 'reminder-stale-pending@example.com';

    private const string EXHAUSTED_EMAIL = 'reminder-exhausted@example.com';

    private const string COLOMBO_EMAIL = 'reminder-colombo@example.com';

    public function run(): void
    {
        if (! app()->isLocal()) {
            $this->command->warn('Reminder demo data is development data, so it only seeds locally.');

            return;
        }

        $now = CarbonImmutable::now('UTC');

        $this->seedEligibleScenarios($now);
        $this->seedSuppressedScenarios($now);
        $this->seedLifecycleScenarios($now);
        $this->seedDeliveryStateScenarios($now);

        $this->command->info('Seeded reminder demo accounts (password: "password"). Run `php artisan reminders:send` to evaluate them:');
        $this->command->info('  Sent: '.implode(', ', [
            self::DUE_EMAIL,
            self::COMBINED_EMAIL,
            self::ROTATION_EMAIL,
            self::MISSED_PRACTICE_EMAIL,
            self::MISSED_REVIEW_EMAIL,
            self::CUSTOM_ATTEMPT_EMAIL,
            self::RETURNED_EMAIL,
            self::UNSELECTED_EMAIL,
            self::COLOMBO_EMAIL,
            self::RETRY_EMAIL,
            self::STALE_PENDING_EMAIL,
        ]));
        $this->command->info('  Skipped: '.implode(', ', [
            self::NOT_DUE_EMAIL,
            self::DISABLED_EMAIL,
            self::NOTHING_SAVED_EMAIL,
            self::NOTHING_DUE_EMAIL,
            self::DONE_TODAY_EMAIL,
            self::FREE_EMAIL,
            self::SUSPENDED_EMAIL,
            self::DELETING_EMAIL,
            self::TRIAL_ENDED_EMAIL,
            self::ALREADY_SENT_EMAIL,
            self::PENDING_EMAIL,
            self::EXHAUSTED_EMAIL,
        ]));
    }

    private function seedEligibleScenarios(CarbonImmutable $now): void
    {
        $dueTime = $this->dueTime('UTC', $now);
        $allDays = Weekday::cases();

        $due = $this->learner(self::DUE_EMAIL, 'Reminder Due');
        $this->seedReviewable($due);
        $this->seedPreference($due, true, $dueTime, $allDays, 'UTC', $now);

        $combined = $this->learner(self::COMBINED_EMAIL, 'Reminder Combined');
        $this->seedReviewable($combined);
        $this->seedPreference($combined, true, $dueTime, $allDays, 'UTC', $now->subDays(3));

        $rotation = $this->learner(self::ROTATION_EMAIL, 'Reminder Rotation');
        $this->seedReviewable($rotation);
        $this->seedPreference($rotation, true, $dueTime, $allDays, 'UTC', $now->subDays(3));
        $this->seedDelivery($rotation, $now->subDays(3)->toDateString(), [
            'slot_key' => $now->subDays(3)->toDateString().' '.$dueTime,
            'kind' => ReminderDeliveryKind::Combined,
            'status' => ReminderDeliveryStatus::Sent,
            'missed_date' => $now->subDays(4)->toDateString(),
            'message_key' => ReminderMessages::next(null)['key'],
            'attempts' => 1,
            'sent_at' => $now->subDays(3),
        ]);

        $missedPractice = $this->learner(self::MISSED_PRACTICE_EMAIL, 'Reminder Missed Practice');
        $this->seedReviewable($missedPractice, $now->subDay());
        $this->seedPreference($missedPractice, true, $dueTime, $allDays, 'UTC', $now->subDays(3));

        $missedReview = $this->learner(self::MISSED_REVIEW_EMAIL, 'Reminder Missed Review');
        $this->seedReviewable($missedReview);
        $this->seedDailyReview($missedReview, $now->subDay(), 'yesterday-review-word');
        $this->seedPreference($missedReview, true, $dueTime, $allDays, 'UTC', $now->subDays(3));

        $customAttempt = $this->learner(self::CUSTOM_ATTEMPT_EMAIL, 'Reminder Custom Attempt');
        $this->seedReviewable($customAttempt);
        $this->seedCustomReviewAttempt($customAttempt, $now->subDay());
        $this->seedPreference($customAttempt, true, $dueTime, $allDays, 'UTC', $now->subDays(3));

        $returned = $this->learner(self::RETURNED_EMAIL, 'Reminder Returned');
        $this->seedReviewable($returned, $now);
        $this->seedPreference($returned, true, $dueTime, $allDays, 'UTC', $now->subDays(3));

        $unselected = $this->learner(self::UNSELECTED_EMAIL, 'Reminder Unselected');
        $this->seedReviewable($unselected);
        $this->seedPreference(
            $unselected,
            true,
            $dueTime,
            [Weekday::from($now->dayOfWeekIso)],
            'UTC',
            $now->subDays(3),
        );

        $colombo = $this->learner(self::COLOMBO_EMAIL, 'Reminder Colombo');
        $this->seedReviewable($colombo);
        $this->seedPreference(
            $colombo,
            true,
            $this->dueTime('Asia/Colombo', $now),
            $allDays,
            'Asia/Colombo',
            $now,
        );
    }

    private function seedSuppressedScenarios(CarbonImmutable $now): void
    {
        $dueTime = $this->dueTime('UTC', $now);
        $allDays = Weekday::cases();

        [$futureTime, $futureTimezone] = $this->notDueSlot($now);
        $notDue = $this->learner(self::NOT_DUE_EMAIL, 'Reminder Not Due');
        $this->seedReviewable($notDue);
        $this->seedPreference($notDue, true, $futureTime, $allDays, $futureTimezone, $now);

        $disabled = $this->learner(self::DISABLED_EMAIL, 'Reminder Disabled');
        $this->seedReviewable($disabled);
        $this->seedPreference(
            $disabled,
            false,
            '18:30',
            [Weekday::Monday, Weekday::Wednesday, Weekday::Friday],
            'Asia/Colombo',
            $now,
        );

        $nothingSaved = $this->learner(self::NOTHING_SAVED_EMAIL, 'Reminder Nothing Saved');
        $this->seedPreference($nothingSaved, true, $dueTime, $allDays, 'UTC', $now);

        $nothingDue = $this->learner(self::NOTHING_DUE_EMAIL, 'Reminder Nothing Due');
        $this->seedEmptySession($nothingDue);
        $this->seedPreference($nothingDue, true, $dueTime, $allDays, 'UTC', $now);

        $doneToday = $this->learner(self::DONE_TODAY_EMAIL, 'Reminder Done Today');
        $this->seedReviewable($doneToday);
        $this->seedDailyReview($doneToday, $now, 'today-review-word');
        $this->seedPreference($doneToday, true, $dueTime, $allDays, 'UTC', $now);
    }

    private function seedLifecycleScenarios(CarbonImmutable $now): void
    {
        $dueTime = $this->dueTime('UTC', $now);
        $allDays = Weekday::cases();

        $free = $this->learner(self::FREE_EMAIL, 'Reminder Free', premium: false);
        $this->seedReviewable($free);
        $this->seedPreference($free, true, $dueTime, $allDays, 'UTC', $now);

        $suspended = $this->learner(self::SUSPENDED_EMAIL, 'Reminder Suspended', suspended: true);
        $this->seedReviewable($suspended);
        $this->seedPreference($suspended, true, $dueTime, $allDays, 'UTC', $now);

        $deleting = $this->learner(self::DELETING_EMAIL, 'Reminder Deleting', pendingDeletion: true);
        $this->seedReviewable($deleting);
        $this->seedPreference($deleting, true, $dueTime, $allDays, 'UTC', $now);

        $trialEnded = $this->learner(
            self::TRIAL_ENDED_EMAIL,
            'Reminder Trial Ended',
            premium: false,
            trialEnded: true,
        );
        $this->seedReviewable($trialEnded);
        $this->seedPreference($trialEnded, true, $dueTime, $allDays, 'UTC', $now);
    }

    private function seedDeliveryStateScenarios(CarbonImmutable $now): void
    {
        $dueTime = $this->dueTime('UTC', $now);
        $allDays = Weekday::cases();
        $today = $now->toDateString();
        $slotKey = $today.' '.$dueTime;
        $yesterday = $now->subDay()->toDateString();

        $alreadySent = $this->learner(self::ALREADY_SENT_EMAIL, 'Reminder Already Sent');
        $this->seedReviewable($alreadySent);
        $this->seedPreference($alreadySent, true, $dueTime, $allDays, 'UTC', $now);
        $this->seedDelivery($alreadySent, $today, [
            'slot_key' => $slotKey,
            'kind' => ReminderDeliveryKind::Reminder,
            'status' => ReminderDeliveryStatus::Sent,
            'attempts' => 1,
            'sent_at' => $now->subMinute(),
        ]);

        $retry = $this->learner(self::RETRY_EMAIL, 'Reminder Retry');
        $this->seedReviewable($retry);
        $this->seedPreference($retry, true, $dueTime, $allDays, 'UTC', $now->subDays(3));
        $this->seedDelivery($retry, $today, [
            'slot_key' => $slotKey,
            'kind' => ReminderDeliveryKind::Combined,
            'status' => ReminderDeliveryStatus::Failed,
            'missed_date' => $yesterday,
            'message_key' => ReminderMessages::next(null)['key'],
            'attempts' => 1,
            'last_error' => 'Seeded example delivery failure.',
        ]);

        $pending = $this->learner(self::PENDING_EMAIL, 'Reminder Pending');
        $this->seedReviewable($pending);
        $this->seedPreference($pending, true, $dueTime, $allDays, 'UTC', $now);
        $this->seedDelivery($pending, $today, [
            'slot_key' => $slotKey,
            'kind' => ReminderDeliveryKind::Reminder,
            'status' => ReminderDeliveryStatus::Pending,
            'attempts' => 0,
        ]);

        $stalePending = $this->learner(self::STALE_PENDING_EMAIL, 'Reminder Stale Pending');
        $this->seedReviewable($stalePending);
        $this->seedPreference($stalePending, true, $dueTime, $allDays, 'UTC', $now);
        $delivery = $this->seedDelivery($stalePending, $today, [
            'slot_key' => $slotKey,
            'kind' => ReminderDeliveryKind::Reminder,
            'status' => ReminderDeliveryStatus::Pending,
            'attempts' => 0,
        ]);
        DB::table('reminder_deliveries')
            ->where('id', $delivery->id)
            ->update(['updated_at' => $now->subMinutes(10)->toDateTimeString()]);

        $exhausted = $this->learner(self::EXHAUSTED_EMAIL, 'Reminder Exhausted');
        $this->seedReviewable($exhausted);
        $this->seedPreference($exhausted, true, $dueTime, $allDays, 'UTC', $now);
        $this->seedDelivery($exhausted, $today, [
            'slot_key' => $slotKey,
            'kind' => ReminderDeliveryKind::Reminder,
            'status' => ReminderDeliveryStatus::Failed,
            'attempts' => ReminderDelivery::MAX_ATTEMPTS,
            'last_error' => 'Seeded example exhaustion.',
        ]);
    }

    private function learner(
        string $email,
        string $name,
        bool $premium = true,
        bool $suspended = false,
        bool $pendingDeletion = false,
        bool $trialEnded = false,
    ): User {
        $existing = User::query()->where('email', $email)->first();

        if ($existing instanceof User) {
            return $existing;
        }

        $factory = User::factory();

        if ($premium) {
            $factory = $factory->premium();
        }

        if ($suspended) {
            $factory = $factory->suspended();
        }

        if ($pendingDeletion) {
            $factory = $factory->pendingDeletion();
        }

        $attributes = [
            'name' => $name,
            'email' => $email,
        ];

        if ($trialEnded) {
            $attributes['trial_ends_at'] = now()->subDay();
            $attributes['trial_used_at'] = now()->subDays(8);
        }

        return $factory->create($attributes);
    }

    /**
     * @param  list<Weekday>  $days
     */
    private function seedPreference(
        User $learner,
        bool $enabled,
        string $time,
        array $days,
        string $timezone,
        CarbonImmutable $enabledAt,
    ): void {
        CurrentLearner::runAs($learner, function () use (
            $learner,
            $enabled,
            $time,
            $days,
            $timezone,
            $enabledAt,
        ): void {
            app(UpdateReminderPreference::class)->handle($enabled, $time, $days, $timezone);

            Setting::query()
                ->where('user_id', (int) $learner->getKey())
                ->where('key', ReminderPreference::ENABLED_KEY)
                ->update(['created_at' => $enabledAt->setTimezone((string) config('app.timezone', 'UTC'))->toDateTimeString()]);
        });
    }

    /**
     * A finished session with one reviewable word, which makes today's daily
     * suggestion a real one. The completed moment is left empty by default so
     * it records no practice day; a scenario can set it to mark activity on a
     * chosen day.
     */
    private function seedReviewable(User $learner, ?CarbonImmutable $completedAt = null): void
    {
        CurrentLearner::runAs($learner, function () use ($learner, $completedAt): void {
            $existing = PracticeSession::query()->ownedBy($learner->id)->first();

            if ($existing instanceof PracticeSession) {
                $existing->questions()->first()?->forceFill(['completed_at' => $completedAt])->save();

                return;
            }

            $topic = Topic::query()->create(['name' => self::TOPIC]);
            $session = PracticeSession::factory()->for($topic)->finished()->create([
                'session_date' => CarbonImmutable::now('UTC')->toDateString(),
            ]);
            $question = PracticeQuestion::factory()->for($session)->create([
                'position' => 1,
                'completed_at' => $completedAt,
                'question_text' => 'Tell me about the small wins in your week.',
                'question_html' => '<p>Tell me about the small wins in your week.</p>',
                'answer_text' => 'I finally baked a loaf that rose properly.',
                'answer_html' => '<p>I finally baked a loaf that rose properly.</p>',
            ]);

            PracticeFeedbackEntry::factory()->for($question)->create([
                'type' => FeedbackType::Vocabulary,
                'content_text' => 'loaf',
                'content_html' => 'loaf',
                'correction_text' => 'a shape of bread',
                'correction_html' => 'a shape of bread',
                'example' => '',
                'example_html' => [],
                'reason' => '',
                'position' => 0,
                'is_split' => true,
                'client_id' => (string) Str::uuid(),
            ]);
        });
    }

    /** A saved session with nothing reviewable in it, so the card says nothing is due. */
    private function seedEmptySession(User $learner): void
    {
        CurrentLearner::runAs($learner, function () use ($learner): void {
            if (PracticeSession::query()->ownedBy($learner->id)->exists()) {
                return;
            }

            $topic = Topic::query()->create(['name' => self::TOPIC.' empty']);
            PracticeSession::factory()->for($topic)->finished()->create([
                'session_date' => CarbonImmutable::now('UTC')->toDateString(),
            ]);
        });
    }

    private function seedDailyReview(
        User $learner,
        CarbonImmutable $moment,
        string $word,
    ): void {
        CurrentLearner::runAs($learner, function () use ($learner, $moment, $word): void {
            $localDate = $moment->setTimezone('UTC')->toDateString();

            $review = Review::query()
                ->ownedBy($learner->id)
                ->where('is_daily_review', true)
                ->whereDate('completed_on', $localDate)
                ->first();

            if (! $review instanceof Review) {
                $review = Review::query()->create([
                    'is_daily_review' => true,
                    'is_custom_review' => false,
                    'completed_on' => $localDate,
                    'finished_at' => $moment,
                ]);
            }

            if ($review->ratings()->doesntExist()) {
                app(RecordRating::class)->handle(
                    $review,
                    FeedbackType::Vocabulary,
                    $word,
                    ReviewRating::Easy,
                );
            }
        });
    }

    private function seedCustomReviewAttempt(User $learner, CarbonImmutable $moment): void
    {
        CurrentLearner::runAs($learner, function () use ($learner, $moment): void {
            $custom = CustomReview::query()
                ->ownedBy($learner->id)
                ->where('name', self::CUSTOM_REVIEW)
                ->first();

            if (! $custom instanceof CustomReview) {
                $custom = CustomReview::factory()
                    ->withItem()
                    ->finished()
                    ->create(['name' => self::CUSTOM_REVIEW]);
            }

            if ($custom->attempts()->doesntExist()) {
                CustomReviewAttempt::factory()->completed()->create([
                    'custom_review_id' => $custom->id,
                    'started_at' => $moment,
                    'finished_at' => $moment,
                ]);
            }
        });
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function seedDelivery(User $learner, string $localDate, array $attributes): ReminderDelivery
    {
        return ReminderDelivery::query()->updateOrCreate(
            [
                'user_id' => $learner->id,
                'local_date' => $localDate,
            ],
            $attributes,
        );
    }

    /** A time earlier than the local clock now, so the slot is already due. */
    private function dueTime(string $timezone, CarbonImmutable $now): string
    {
        $local = $now->setTimezone($timezone);

        if ($local->hour === 0 && $local->minute < 5) {
            return '00:00';
        }

        return $local->subMinutes(5)->format('H:i');
    }

    /**
     * A time after the local clock now in a zone where five minutes still fit
     * before midnight, so the learner is enabled but not due yet.
     *
     * @return array{0: string, 1: string}
     */
    private function notDueSlot(CarbonImmutable $now): array
    {
        foreach (['UTC', 'America/New_York', 'America/Los_Angeles', 'Pacific/Honolulu'] as $timezone) {
            $local = $now->setTimezone($timezone);
            $future = $local->addMinutes(5);

            if ($future->isSameDay($local)) {
                return [$future->format('H:i'), $timezone];
            }
        }

        return ['23:59', 'UTC'];
    }
}
