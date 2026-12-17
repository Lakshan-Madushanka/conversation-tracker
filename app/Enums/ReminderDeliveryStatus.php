<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Where one reminder delivery for a learner and local day stands.
 */
enum ReminderDeliveryStatus: string
{
    case Pending = 'pending';

    case Sent = 'sent';

    case Failed = 'failed';
}
