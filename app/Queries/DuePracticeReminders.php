<?php

declare(strict_types=1);

namespace App\Queries;

use App\Enums\ReminderDeliveryKind;
use App\Enums\ReminderDeliveryStatus;
use App\Models\ReminderDelivery;
use App\Models\Setting;
use App\Models\User;
use App\Support\CurrentLearner;
use App\Support\ReminderPreference;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Http\Request;

/**
 * Learners whose chosen local time has arrived on a selected day.
 *
 * Every learner's clock is evaluated in the zone saved with their reminder,
 * never the server's, and the read is idempotent: once a day's reminder is
 * sent (or exhausts its attempts) it is no longer offered. A reminder is only
 * due when the learner can use Review right now and today's daily suggestion
 * has something to start; already-reviewed, nothing-due and empty learners
 * are left out so a nudge never reaches a dead end. Nothing is written here.
 *
 * @phpstan-type Candidate array{
 *     user: User,
 *     local_date: string,
 *     slot_key: string,
 *     timezone: string,
 *     preference: array{enabled: bool, time: string, days: list<int>, timezone: string},
 *     enabled_since: string|null,
 *     kind: ReminderDeliveryKind,
 *     missed_date: string|null,
 *     message_key: string|null,
 * }
 */
final readonly class DuePracticeReminders
{
    private const array SETTING_KEYS = [
        ReminderPreference::ENABLED_KEY,
        ReminderPreference::TIME_KEY,
        ReminderPreference::DAYS_KEY,
        ReminderPreference::TIMEZONE_KEY,
    ];

    public function __construct(
        private TodaysReview $todaysReview,
        private PracticeFollowUp $followUp,
    ) {}

    /**
     * @return list<Candidate>
     */
    public function read(): array
    {
        $candidates = [];

        Setting::query()
            ->where('key', ReminderPreference::ENABLED_KEY)
            ->where('value', '1')
            ->orderBy('id')
            ->chunkById(100, function (EloquentCollection $rows) use (&$candidates): void {
                foreach ($this->chunkCandidates($rows) as $candidate) {
                    $candidates[] = $candidate;
                }
            });

        if ($candidates === []) {
            return [];
        }

        $deliveries = ReminderDelivery::query()
            ->whereIn('user_id', array_values(array_unique(array_map(
                static fn (array $candidate): int => (int) $candidate['user']->getKey(),
                $candidates,
            ))))
            ->whereIn('local_date', array_values(array_unique(array_map(
                static fn (array $candidate): string => $candidate['local_date'],
                $candidates,
            ))))
            ->get()
            ->keyBy(static fn (ReminderDelivery $delivery): string => $delivery->user_id.'|'.$delivery->local_date);

        $due = [];

        foreach ($candidates as $candidate) {
            $existing = $deliveries->get(
                $candidate['user']->id.'|'.$candidate['local_date'],
            );

            if ($existing instanceof ReminderDelivery) {
                if ($existing->status === ReminderDeliveryStatus::Sent) {
                    continue;
                }

                if ($existing->status === ReminderDeliveryStatus::Failed
                    && $existing->attempts >= ReminderDelivery::MAX_ATTEMPTS) {
                    continue;
                }
            }

            if (! $this->hasDailySuggestion($candidate['user'], $candidate['timezone'])) {
                continue;
            }

            $followUp = $this->followUp->for(
                $candidate['user'],
                $candidate['preference'],
                $candidate['local_date'],
                $candidate['enabled_since'],
            );

            if ($followUp !== null) {
                $candidate['kind'] = ReminderDeliveryKind::Combined;
                $candidate['missed_date'] = $followUp['missed_date'];
                $candidate['message_key'] = $followUp['message_key'];
            }

            $due[] = $candidate;
        }

        return $due;
    }

    /**
     * @param  EloquentCollection<int, Setting>  $rows
     * @return list<Candidate>
     */
    private function chunkCandidates(EloquentCollection $rows): array
    {
        $userIds = $rows->pluck('user_id')
            ->map(static fn (mixed $id): int => (int) $id)
            ->unique()
            ->values()
            ->all();

        if ($userIds === []) {
            return [];
        }

        $users = User::query()
            ->with('subscriptions')
            ->whereIn('id', $userIds)
            ->get()
            ->keyBy('id');

        $settings = Setting::query()
            ->whereIn('user_id', $userIds)
            ->whereIn('key', self::SETTING_KEYS)
            ->get()
            ->groupBy('user_id');

        $candidates = [];

        foreach ($userIds as $userId) {
            $user = $users->get($userId);

            if (! $user instanceof User || ! $user->canReceivePracticeReminders()) {
                continue;
            }

            /** @var array<string, mixed> $values */
            $values = [];
            $enabledSince = null;

            foreach ($settings->get($userId, []) as $setting) {
                $values[$setting->key] = $setting->value;

                if ($setting->key === ReminderPreference::ENABLED_KEY && $setting->created_at !== null) {
                    $enabledSince = $setting->created_at->toDateTimeString();
                }
            }

            $preference = ReminderPreference::fromValues($values);

            if (! $preference['enabled'] || $preference['days'] === []) {
                continue;
            }

            $localNow = CarbonImmutable::now($preference['timezone']);

            if (! in_array($localNow->dayOfWeekIso, $preference['days'], true)) {
                continue;
            }

            if ($localNow->format('H:i') < $preference['time']) {
                continue;
            }

            $localDate = $localNow->toDateString();

            $candidates[] = [
                'user' => $user,
                'local_date' => $localDate,
                'slot_key' => $localDate.' '.$preference['time'],
                'timezone' => $preference['timezone'],
                'preference' => $preference,
                'enabled_since' => $enabledSince,
                'kind' => ReminderDeliveryKind::Reminder,
                'missed_date' => null,
                'message_key' => null,
            ];
        }

        return $candidates;
    }

    /**
     * Whether today's daily suggestion has something the learner can start.
     * The card's existing rules decide, so the nudge agrees with Review Home:
     * done, nothing-due and nothing-saved all stay quiet.
     */
    private function hasDailySuggestion(User $user, string $timezone): bool
    {
        $request = Request::create('/', 'GET', ['tz' => $timezone]);

        /** @var array{state: string, count: int|null, minutes: int|null, mix: string|null, canReviewMore: bool|null} $card */
        $card = CurrentLearner::runAs(
            $user,
            fn (): array => $this->todaysReview->card($request),
        );

        return $card['state'] === 'suggest';
    }
}
