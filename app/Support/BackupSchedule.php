<?php

declare(strict_types=1);

namespace App\Support;

/**
 * The fixed facts of the backup schedule: when a daily copy runs, how many
 * copies are kept, and the settings keys that remember the learner's choice.
 *
 * These are product decisions, not preferences, so they live in one place the
 * screen, the command and the retention action all read. The daily time is the
 * app's own timezone, which is what "one copy each day" means to the learner.
 */
final readonly class BackupSchedule
{
    /** The local time a daily run starts, settled as 02:00 app time. */
    public const string DAILY_AT = '02:00';

    /** The number of stored copies kept, whichever run is older. */
    public const int RETAINED_COPIES = 5;

    /** Whether automatic daily backups are switched on. */
    public const string ENABLED_KEY = 'backup_schedule_enabled';

    /** When the schedule was last switched on, so a due date can be explained. */
    public const string ENABLED_AT_KEY = 'backup_schedule_enabled_at';

    /** When the daily run last tried, whether or not it succeeded. */
    public const string LAST_ATTEMPT_AT_KEY = 'backup_schedule_last_attempt_at';

    /** Whether that last daily attempt produced a stored copy. */
    public const string LAST_ATTEMPT_SUCCEEDED_KEY = 'backup_schedule_last_attempt_succeeded';
}
