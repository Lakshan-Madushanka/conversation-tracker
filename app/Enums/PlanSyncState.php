<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Where a plan's Stripe price sync stands right now.
 *
 * A plan without a current Stripe price cannot be sold. Once configured, the
 * plan is syncing while a superseded price still awaits the subscriber move,
 * failed when automatic retries are exhausted and waiting for an admin, and
 * synced when no pending price remains.
 */
enum PlanSyncState: string
{
    case Unconfigured = 'unconfigured';

    case Synced = 'synced';

    case Pending = 'pending';

    case Failed = 'failed';
}
