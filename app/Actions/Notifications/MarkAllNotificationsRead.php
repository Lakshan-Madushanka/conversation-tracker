<?php

declare(strict_types=1);

namespace App\Actions\Notifications;

use App\Models\User;

/**
 * Acknowledges everything the account has not read yet.
 *
 * One statement rather than a loop of saves: the learner is saying they have
 * caught up, and a notice that arrived mid-click is better left unread than
 * falsely marked.
 */
final readonly class MarkAllNotificationsRead
{
    /** @return int the notices that were unread */
    public function handle(User $user): int
    {
        return $user->notifications()->whereNull('read_at')->update(['read_at' => now()]);
    }
}
