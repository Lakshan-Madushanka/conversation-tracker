<?php

declare(strict_types=1);

namespace App\Actions\Notifications;

use App\Models\User;
use Illuminate\Notifications\DatabaseNotification;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Acknowledges one notice, and every copy of the condition it reports.
 *
 * A repeated failure is stored again rather than updated, so dismissing the
 * banner a retry produced has to clear the older copies too; otherwise the next
 * poll would pin the same warning back over the screen. The row is looked up
 * through the account's own notices, so another learner's id simply is not there.
 */
final readonly class MarkNotificationRead
{
    public function handle(User $user, string $notificationId): void
    {
        $notification = $user->notifications()
            ->whereKey($notificationId)
            ->first();

        if (! $notification instanceof DatabaseNotification) {
            throw new NotFoundHttpException;
        }

        $key = $notification->data['alert_key'] ?? null;

        $unread = $user->notifications()->whereNull('read_at');

        if (is_string($key) && $key !== '') {
            $unread->where(
                fn ($query) => $query
                    ->whereKey($notification->getKey())
                    ->orWhere('data->alert_key', $key),
            );
        } else {
            $unread->whereKey($notification->getKey());
        }

        $unread->update(['read_at' => now()]);
    }
}
