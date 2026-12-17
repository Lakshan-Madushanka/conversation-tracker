<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * The outcome of one attempt to hand a due reminder to the learner.
 */
enum ReminderDeliveryResult: string
{
    case Sent = 'sent';

    case Failed = 'failed';

    case Skipped = 'skipped';
}
