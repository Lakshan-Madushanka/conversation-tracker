<?php

declare(strict_types=1);

namespace App\Queries;

use App\Enums\ReminderDeliveryStatus;
use App\Models\ReminderDelivery;
use App\Models\Setting;
use App\Models\User;
use App\Support\ReminderPreference;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;

/**
 * Learners whose chosen local time has arrived on a selected day.
 *
 * Every learner's clock is evaluated in the zone saved with their reminder,
 * never the server's, and the read is idempotent: once a day's reminder is
 * sent (or exhausts its attempts) it is no longer offered. Suspended and
 * deletion-pending accounts are left out. Nothing is written here.
 */
final readonly class DuePracticeReminders
{
    private const array SETTING_KEYS = [
        ReminderPreference::ENABLED_KEY,
        ReminderPreference::TIME_KEY,
        ReminderPreference::DAYS_KEY,
        ReminderPreference::TIMEZONE_KEY,
    ];

    /**
     * @return list<array{
     *     user: User,
     *     local_date: string,
     *     slot_key: string
     * }>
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

            $due[] = $candidate;
        }

        return $due;
    }

    /**
     * @param  EloquentCollection<int, Setting>  $rows
     * @return list<array{user: User, local_date: string, slot_key: string}>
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

            if (! $user instanceof User || $user->isSuspended() || $user->isPendingDeletion()) {
                continue;
            }

            /** @var array<string, mixed> $values */
            $values = [];

            foreach ($settings->get($userId, []) as $setting) {
                $values[$setting->key] = $setting->value;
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
            ];
        }

        return $candidates;
    }
}
