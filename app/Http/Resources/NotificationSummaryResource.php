<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Enums\NotificationVariant;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Notifications\DatabaseNotification;

/**
 * What the chrome needs to decide whether to ask again: how much is unread, the
 * totals behind each filter, and the alerts pinned above every screen.
 *
 * The bell polls this, so it stays one round trip. The alerts are already
 * collapsed by condition, and each carries the same shape the inbox list uses so
 * dismissing one banner and reading one row are the same operation.
 *
 * @phpstan-type Summary array{
 *     unread_count: int,
 *     counts: list<array{variant: NotificationVariant, count: int}>,
 *     alerts: list<DatabaseNotification>,
 * }
 */
final class NotificationSummaryResource extends JsonResource
{
    /** @param  Summary  $summary */
    public function __construct(array $summary)
    {
        parent::__construct($summary);
    }

    /**
     * The filter chips in the order they are offered, each with its total.
     *
     * @param  list<array{variant: NotificationVariant, count: int}>  $counts
     * @return list<array{variant: string, label: string, plural_label: string, count: int}>
     */
    public static function chips(array $counts): array
    {
        return array_map(
            static fn (array $row): array => [
                'variant' => $row['variant']->value,
                'label' => $row['variant']->label(),
                'plural_label' => $row['variant']->pluralLabel(),
                'count' => $row['count'],
            ],
            $counts,
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var Summary $summary */
        $summary = $this->resource;

        return [
            'unread_count' => $summary['unread_count'],
            'counts' => self::chips($summary['counts']),
            'alerts' => NotificationResource::collection($summary['alerts'])->resolve($request),
        ];
    }
}
