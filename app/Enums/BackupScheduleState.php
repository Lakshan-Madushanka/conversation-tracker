<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Where the daily backup schedule stands right now.
 *
 * The state is what the panel explains, so it names the learner's situation
 * rather than a database value: off, waiting for the next run, running as it
 * should, or showing a run that failed or never happened.
 */
enum BackupScheduleState: string
{
    case Off = 'off';

    case Pending = 'pending';

    case Current = 'current';

    case Failed = 'failed';

    case Missed = 'missed';

    /** Whether the last due run happened and produced a copy. */
    public function isCurrent(): bool
    {
        return $this === self::Current;
    }

    /** Whether something should have run and did not. */
    public function isMissed(): bool
    {
        return $this === self::Missed;
    }
}
