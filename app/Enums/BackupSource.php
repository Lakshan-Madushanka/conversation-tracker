<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Which kind of run produced a stored database copy.
 *
 * The learner sees both in the same list, so the source is recorded once when
 * the copy is made rather than guessed later from its name. A manual copy and a
 * scheduled copy are otherwise the same file, stored the same way.
 */
enum BackupSource: string
{
    case Manual = 'manual';

    case Scheduled = 'scheduled';

    /** The quiet word the stored-copy list uses for this run. */
    public function label(): string
    {
        return match ($this) {
            self::Manual => 'Created by you',
            self::Scheduled => 'Daily backup',
        };
    }
}
