<?php

declare(strict_types=1);

namespace App\Queries;

use App\Enums\NotificationVariant;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Notifications\DatabaseNotification;

/**
 * Everything the inbox surfaces for one account.
 *
 * The rows come from the standard notifications table, so the variant, the
 * alert flag and the alert key are read out of the stored payload rather than
 * from columns of their own. A learner holds a handful of notices, which is why
 * the alert collapse runs over the unread alerts in PHP instead of a grouped
 * query written differently for each database.
 *
 * The counts deliberately ignore the filter in force: a learner who opens the
 * error filter still needs to see that three warnings are waiting behind it.
 */
final readonly class NotificationInbox
{
    /** Rows on one page of the inbox. */
    public const int PER_PAGE = 20;

    /** Rows the bell previews before sending the learner to the inbox. */
    public const int PREVIEW_ROWS = 6;

    /**
     * One page of the inbox, newest first, optionally narrowed to one variant.
     *
     * @return LengthAwarePaginator<int, DatabaseNotification>
     */
    public function paginate(User $user, ?NotificationVariant $variant = null, int $page = 1): LengthAwarePaginator
    {
        $rows = $this->newest($user);

        if ($variant instanceof NotificationVariant) {
            $rows->where('data->variant', $variant->value);
        }

        return $rows->paginate(self::PER_PAGE, ['*'], 'page', $page);
    }

    /**
     * The newest notices, unfiltered, for the bell's preview.
     *
     * @return Collection<int, DatabaseNotification>
     */
    public function preview(User $user): Collection
    {
        return $this->newest($user)->limit(self::PREVIEW_ROWS)->get();
    }

    /**
     * How many notices each variant holds, in the order the filters are offered.
     *
     * @return list<array{variant: NotificationVariant, count: int}>
     */
    public function counts(User $user): array
    {
        $totals = $this->rows($user)
            ->selectRaw("json_extract(data, '$.variant') as variant, count(*) as aggregate")
            ->groupBy('variant')
            ->pluck('aggregate', 'variant');

        return array_map(
            static fn (NotificationVariant $case): array => [
                'variant' => $case,
                'count' => (int) ($totals[$case->value] ?? 0),
            ],
            NotificationVariant::cases(),
        );
    }

    /**
     * The unread alerts, one per open condition, newest first.
     *
     * Repeated deliveries of the same condition carry the same key and are
     * dismissed together, so only the newest of them is worth pinning. A notice
     * without a key is its own condition and never collapses.
     *
     * @return list<DatabaseNotification>
     */
    public function alerts(User $user): array
    {
        $rows = $this->newest($user)
            ->whereNull('read_at')
            ->where('data->alert', true)
            ->get();

        $alerts = [];
        $keys = [];

        foreach ($rows as $notification) {
            $key = $notification->data['alert_key'] ?? null;

            if (is_string($key)) {
                if (isset($keys[$key])) {
                    continue;
                }

                $keys[$key] = true;
            }

            $alerts[] = $notification;
        }

        return $alerts;
    }

    /** How many notices await their first read. */
    public function unreadCount(User $user): int
    {
        return $this->rows($user)->whereNull('read_at')->count();
    }

    /**
     * The account's own notice rows.
     *
     * @return Builder<DatabaseNotification>
     */
    private function rows(User $user): Builder
    {
        return DatabaseNotification::query()->whereMorphedTo('notifiable', $user);
    }

    /**
     * The account's notices, newest first. The id breaks a tie inside one second
     * so a page boundary never repeats or drops a row.
     *
     * @return Builder<DatabaseNotification>
     */
    private function newest(User $user): Builder
    {
        return $this->rows($user)->orderByDesc('created_at')->orderByDesc('id');
    }
}
