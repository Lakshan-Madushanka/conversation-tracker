<?php

declare(strict_types=1);

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * One month of Home's Daily activity: the two series, every local day of the
 * month, the month controls and the plain totals the card states in words.
 */
final class HomeDailyActivityResource extends JsonResource
{
    /**
     * @param  array{
     *     month: array{key: string, label: string, year: int, month: int, is_current: bool},
     *     current_month: string,
     *     previous_month: string,
     *     next_month: string|null,
     *     days: list<array{
     *         key: string,
     *         day: int,
     *         weekday: string,
     *         label: string,
     *         conversations_completed: int,
     *         reviews_finished: int
     *     }>,
     *     totals: array{conversations_completed: int, reviews_finished: int},
     *     has_activity: bool
     * }  $activity
     */
    public function __construct(array $activity)
    {
        parent::__construct($activity);
    }

    /**
     * @return array{
     *     month: array{key: string, label: string, year: int, month: int, is_current: bool},
     *     current_month: string,
     *     previous_month: string,
     *     next_month: string|null,
     *     days: list<array{
     *         key: string,
     *         day: int,
     *         weekday: string,
     *         label: string,
     *         conversations_completed: int,
     *         reviews_finished: int
     *     }>,
     *     totals: array{conversations_completed: int, reviews_finished: int},
     *     has_activity: bool
     * }
     */
    public function toArray(Request $request): array
    {
        /** @var array{
         *     month: array{key: string, label: string, year: int, month: int, is_current: bool},
         *     current_month: string,
         *     previous_month: string,
         *     next_month: string|null,
         *     days: list<array{
         *         key: string,
         *         day: int,
         *         weekday: string,
         *         label: string,
         *         conversations_completed: int,
         *         reviews_finished: int
         *     }>,
         *     totals: array{conversations_completed: int, reviews_finished: int},
         *     has_activity: bool
         * } $activity
         */
        $activity = $this->resource;

        return $activity;
    }
}
