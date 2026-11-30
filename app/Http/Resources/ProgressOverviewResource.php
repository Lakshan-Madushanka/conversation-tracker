<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Support\ProgressNumbers;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Everything the Progress page shows: the session-derived numbers, the recent
 * mistake chart, the weekly summary, one honest highlight and the separate
 * review-activity totals.
 */
final class ProgressOverviewResource extends JsonResource
{
    /**
     * @param  array{
     *     numbers: ProgressNumbers,
     *     mistakes: array{
     *         weeks: list<array{key: string, label: string, short_label: string}>,
     *         series: list<array{key: string, said: string, correction: string, total: int, weeks: list<int>}>,
     *         weekly_totals: array<string, int>,
     *         has_any: bool,
     *         has_data: bool,
     *         has_trend: bool
     *     },
     *     weekly_summary: array<string, mixed>|null,
     *     highlight: array<string, mixed>|null,
     *     review_activity: array{
     *         items_practised: int,
     *         review_days: int,
     *         reviews_finished: int
     *     }
     * }  $overview
     */
    public function __construct(array $overview)
    {
        parent::__construct($overview);
    }

    /**
     * @return array{
     *     progress: array<string, int>,
     *     mistakes: array{
     *         weeks: list<array{key: string, label: string, short_label: string}>,
     *         series: list<array{key: string, said: string, correction: string, total: int, weeks: list<int>}>,
     *         has_any: bool,
     *         has_data: bool,
     *         has_trend: bool
     *     },
     *     weekly_summary: array<string, mixed>|null,
     *     highlight: array<string, mixed>|null,
     *     review_activity: array{
     *         items_practised: int,
     *         review_days: int,
     *         reviews_finished: int
     *     }
     * }
     */
    public function toArray(Request $request): array
    {
        /** @var array{
         *     numbers: ProgressNumbers,
         *     mistakes: array{
         *         weeks: list<array{key: string, label: string, short_label: string}>,
         *         series: list<array{key: string, said: string, correction: string, total: int, weeks: list<int>}>,
         *         weekly_totals: array<string, int>,
         *         has_any: bool,
         *         has_data: bool,
         *         has_trend: bool
         *     },
         *     weekly_summary: array<string, mixed>|null,
         *     highlight: array<string, mixed>|null,
         *     review_activity: array{
         *         items_practised: int,
         *         review_days: int,
         *         reviews_finished: int
         *     }
         * } $overview
         */
        $overview = $this->resource;
        $mistakes = $overview['mistakes'];

        return [
            'progress' => ProgressNumbersResource::make($overview['numbers'])->resolve(),
            'mistakes' => [
                'weeks' => $mistakes['weeks'],
                'series' => $mistakes['series'],
                'has_any' => $mistakes['has_any'],
                'has_data' => $mistakes['has_data'],
                'has_trend' => $mistakes['has_trend'],
            ],
            'weekly_summary' => $overview['weekly_summary'],
            'highlight' => $overview['highlight'],
            'review_activity' => $overview['review_activity'],
        ];
    }
}
