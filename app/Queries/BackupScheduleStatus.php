<?php

declare(strict_types=1);

namespace App\Queries;

use App\Enums\BackupScheduleState;
use App\Models\SystemSetting;
use App\Support\BackupSchedule;
use Carbon\CarbonImmutable;

/**
 * What the installation's daily backup switch is doing right now.
 *
 * The expected moment is the latest time the schedule should have run: today's
 * 02:00 when that has passed, otherwise the next one. A run that was due but has
 * no attempt, or whose last attempt failed, is shown honestly instead of being
 * replaced by a newer-looking date. The shared last-backup date is untouched
 * here; this reads the schedule's own record.
 */
final readonly class BackupScheduleStatus
{
    /**
     * @return array{
     *     enabled: bool,
     *     daily_at: string,
     *     state: BackupScheduleState,
     *     expected_at: CarbonImmutable|null,
     *     last_attempt_at: CarbonImmutable|null,
     *     last_attempt_succeeded: bool|null
     * }
     */
    public function current(): array
    {
        $enabled = $this->boolean(BackupSchedule::ENABLED_KEY) ?? false;
        $enabledAt = $this->moment(BackupSchedule::ENABLED_AT_KEY);
        $lastAttemptAt = $this->moment(BackupSchedule::LAST_ATTEMPT_AT_KEY);
        $lastAttemptSucceeded = $this->boolean(BackupSchedule::LAST_ATTEMPT_SUCCEEDED_KEY);
        $now = CarbonImmutable::now();

        if (! $enabled) {
            return [
                'enabled' => false,
                'daily_at' => BackupSchedule::DAILY_AT,
                'state' => BackupScheduleState::Off,
                'expected_at' => null,
                'last_attempt_at' => $lastAttemptAt,
                'last_attempt_succeeded' => $lastAttemptSucceeded,
            ];
        }

        $expectedAt = $this->mostRecentExpectedAt($now, $enabledAt);

        return [
            'enabled' => true,
            'daily_at' => BackupSchedule::DAILY_AT,
            'state' => $this->state($now, $expectedAt, $lastAttemptAt, $lastAttemptSucceeded),
            'expected_at' => $expectedAt,
            'last_attempt_at' => $lastAttemptAt,
            'last_attempt_succeeded' => $lastAttemptSucceeded,
        ];
    }

    private function state(
        CarbonImmutable $now,
        CarbonImmutable $expectedAt,
        ?CarbonImmutable $lastAttemptAt,
        ?bool $lastAttemptSucceeded,
    ): BackupScheduleState {
        if ($expectedAt->greaterThan($now)) {
            return BackupScheduleState::Pending;
        }

        if (! $lastAttemptAt instanceof CarbonImmutable || $lastAttemptAt->lessThan($expectedAt)) {
            return BackupScheduleState::Missed;
        }

        return $lastAttemptSucceeded === true
            ? BackupScheduleState::Current
            : BackupScheduleState::Failed;
    }

    /**
     * The latest moment the schedule should have run, never earlier than the
     * learner switched it on.
     */
    private function mostRecentExpectedAt(CarbonImmutable $now, ?CarbonImmutable $enabledAt): CarbonImmutable
    {
        [$hour, $minute] = array_map(
            static fn (string $part): int => (int) $part,
            explode(':', BackupSchedule::DAILY_AT),
        );

        $candidate = $now->setTime($hour, $minute);

        if ($candidate->greaterThan($now)) {
            $candidate = $candidate->subDay();
        }

        if ($enabledAt instanceof CarbonImmutable && $candidate->lessThan($enabledAt)) {
            $candidate = $enabledAt->setTime($hour, $minute);

            if ($candidate->lessThan($enabledAt)) {
                $candidate = $candidate->addDay();
            }
        }

        return $candidate;
    }

    private function moment(string $key): ?CarbonImmutable
    {
        $value = SystemSetting::query()->where('key', $key)->value('value');

        return $value === null ? null : CarbonImmutable::parse($value);
    }

    private function boolean(string $key): ?bool
    {
        $value = SystemSetting::query()->where('key', $key)->value('value');

        if ($value === null) {
            return null;
        }

        return $value === '1';
    }
}
