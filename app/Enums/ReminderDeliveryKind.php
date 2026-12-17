<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * What a reminder delivery carried: the ordinary daily invite, a missed-day
 * follow-up, or the two combined into one nudge for the same slot.
 */
enum ReminderDeliveryKind: string
{
    case Reminder = 'reminder';

    case FollowUp = 'follow_up';

    case Combined = 'combined';
}
