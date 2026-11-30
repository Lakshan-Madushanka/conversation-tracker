<?php

declare(strict_types=1);

namespace App\Queries;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * The review practice the learner has actually done, all time.
 *
 * Every ordinary sitting — the daily suggestion, Review a bit more and Quick
 * review — lives in `reviews` with its ratings in `ratings`. Saved custom
 * reviews keep their ratings on their own attempt rows, so reading these two
 * tables can never count a custom attempt.
 *
 * An item is one rating row: rating the same item again in the same sitting
 * keeps one row, practising it in another sitting adds another, and undoing a
 * rating removes it. Review days are the learner-local days of the rating's own
 * moment, the same day rule practice days use. Finished reviews are sittings
 * that reached their end or were finished early and still hold a rating, so a
 * sitting whose ratings were all undone stops counting.
 *
 * The whole read is one lean query, so the cost does not grow with the number
 * of sittings in separate round trips.
 */
final readonly class ProgressReviewActivity
{
    /**
     * @return array{items_practised: int, review_days: int, reviews_finished: int}
     */
    public function read(string $timezone): array
    {
        $rows = DB::query()
            ->from('ratings')
            ->join('reviews', 'reviews.id', '=', 'ratings.review_id')
            ->get(['ratings.review_id', 'ratings.created_at', 'reviews.finished_at']);

        /** @var array<string, true> $days */
        $days = [];
        /** @var array<int, true> $finished */
        $finished = [];

        foreach ($rows as $row) {
            $days[CarbonImmutable::parse((string) $row->created_at)
                ->setTimezone($timezone)
                ->format('Y-m-d')] = true;

            if ($row->finished_at !== null) {
                $finished[(int) $row->review_id] = true;
            }
        }

        return [
            'items_practised' => $rows->count(),
            'review_days' => count($days),
            'reviews_finished' => count($finished),
        ];
    }
}
