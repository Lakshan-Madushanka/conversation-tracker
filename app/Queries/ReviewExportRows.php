<?php

declare(strict_types=1);

namespace App\Queries;

use App\Enums\FeedbackType;
use App\Models\CustomReview;
use App\Models\CustomReviewAttempt;
use App\Models\CustomReviewAttemptItem;
use App\Models\CustomReviewItem;
use App\Models\Rating;
use App\Models\Review;
use App\Models\ReviewItem;
use App\Support\LearnerDay;
use App\Support\ReviewExport;
use Carbon\CarbonImmutable;
use DateTimeInterface;
use Generator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * The learner's practice history, shaped into the rows of a spreadsheet.
 *
 * Three grains make up the file's history: a rating inside one sitting, a member
 * of a saved set, and a snapshot inside one attempt. Each is read in the order
 * the learner met it, and each keeps to its own kind of record — the sitting and
 * the membership name an item and read its current words, while an attempt quotes
 * the snapshot it took and never looks at the source again.
 *
 * Days are the learner's own, so a rating given late on an evening lands on the
 * evening rather than on the server's next day.
 *
 * Rows arrive a page at a time, so a long history is exported whole without
 * holding it in memory at once. Nothing here writes: an export reads the
 * learner's history and cannot rate, schedule or resettle any of it.
 */
final readonly class ReviewExportRows
{
    /** Sittings, sets and attempts read at a time while the workbook is written. */
    private const int PAGE_SIZE = 50;

    public function __construct(
        private LearnerDay $day = new LearnerDay,
        private ExportItemWords $words = new ExportItemWords,
    ) {}

    /**
     * One row per rating the learner gave, under the sitting that holds it.
     *
     * @return Generator<int, array<int, mixed>>
     */
    public function historyRows(): Generator
    {
        for ($page = 1; ; $page++) {
            $reviews = $this->sittings()->forPage($page, self::PAGE_SIZE)->get();

            if ($reviews->isEmpty()) {
                break;
            }

            $words = $this->words->forItems($this->references($reviews->flatMap(
                fn (Review $review): Collection => $review->ratings,
            )));

            foreach ($reviews as $review) {
                /** @var array<string, ReviewItem> $items */
                $items = [];

                foreach ($review->items as $item) {
                    $items[$item->kind->value."\u{0}".$item->item_identity] = $item;
                }

                foreach ($review->ratings->sortBy('id') as $rating) {
                    $key = $rating->kind->value."\u{0}".$rating->item_identity;

                    yield from ReviewExport::historyRowsFor(
                        $review,
                        $items[$key] ?? null,
                        $rating,
                        $words[$key] ?? '',
                        $this->dayOf($rating->created_at),
                    );
                }
            }
        }
    }

    /**
     * One row per saved custom review, counted the way its own listing counts it.
     *
     * @return Generator<int, array<int, mixed>>
     */
    public function customReviewRows(): Generator
    {
        for ($page = 1; ; $page++) {
            $reviews = $this->savedReviews()->forPage($page, self::PAGE_SIZE)->get();

            if ($reviews->isEmpty()) {
                break;
            }

            foreach ($reviews as $review) {
                yield from ReviewExport::customReviewRowsFor(
                    $review,
                    (int) $review->items_count,
                    (int) $review->attempts_count,
                    $this->dayOf($review->created_at),
                );
            }
        }
    }

    /**
     * One row per member of a saved review, in the order it joined, with the
     * words that member has now.
     *
     * @return Generator<int, array<int, mixed>>
     */
    public function customReviewItemRows(): Generator
    {
        for ($page = 1; ; $page++) {
            $reviews = $this->savedReviews()->forPage($page, self::PAGE_SIZE)->get();

            if ($reviews->isEmpty()) {
                break;
            }

            $members = $this->membersOf($reviews);
            $words = $this->words->forItems($this->references(array_merge(...array_values($members))));

            foreach ($reviews as $review) {
                foreach ($members[$review->id] ?? [] as $item) {
                    yield from ReviewExport::customReviewItemRowsFor(
                        $review,
                        $item,
                        $words[$item->kind->value."\u{0}".$item->item_identity] ?? '',
                        $this->dayOf($item->added_at),
                    );
                }
            }
        }
    }

    /**
     * One row per item inside one attempt, in the order the learner met it.
     *
     * @return Generator<int, array<int, mixed>>
     */
    public function attemptRows(): Generator
    {
        for ($page = 1; ; $page++) {
            $attempts = $this->attempts()->forPage($page, self::PAGE_SIZE)->get();

            if ($attempts->isEmpty()) {
                break;
            }

            foreach ($attempts as $attempt) {
                $startedOn = $this->dayOf($attempt->started_at);
                $finishedOn = $this->dayOf($attempt->finished_at);

                foreach ($attempt->items as $item) {
                    yield from ReviewExport::attemptRowsFor(
                        $attempt,
                        $item,
                        $startedOn,
                        $finishedOn,
                        $this->dayOf($item->rated_at),
                        $this->dayOf($item->skipped_at),
                    );
                }
            }
        }
    }

    /** How many sittings the file covers. */
    public function sittingCount(): int
    {
        return Review::query()->count();
    }

    /** How many ratings the file covers. */
    public function ratingCount(): int
    {
        return Rating::query()->count();
    }

    /** How many saved custom reviews the file covers. */
    public function customReviewCount(): int
    {
        return CustomReview::query()->count();
    }

    /** How many members those saved reviews hold. */
    public function customReviewItemCount(): int
    {
        return CustomReviewItem::query()->count();
    }

    /** How many attempts the learner made at saved reviews. */
    public function attemptCount(): int
    {
        return CustomReviewAttempt::query()->count();
    }

    /** How many snapshotted cards those attempts hold. */
    public function attemptItemCount(): int
    {
        return CustomReviewAttemptItem::query()->count();
    }

    /**
     * The sittings, oldest first, with the items they were built from and the
     * ratings they left behind.
     *
     * @return Builder<Review>
     */
    private function sittings(): Builder
    {
        return Review::query()
            ->with(['items', 'ratings'])
            ->orderBy('id');
    }

    /**
     * The saved reviews, oldest first, counted without one query apiece.
     *
     * @return Builder<CustomReview>
     */
    private function savedReviews(): Builder
    {
        return CustomReview::query()
            ->withCount(['items', 'attempts'])
            ->orderBy('id');
    }

    /**
     * @return Builder<CustomReviewAttempt>
     */
    private function attempts(): Builder
    {
        return CustomReviewAttempt::query()
            ->with(['review', 'items'])
            ->orderBy('id');
    }

    /**
     * The members of one page of saved reviews, grouped by the review that holds
     * them and in the order each joined.
     *
     * @param  Collection<int, CustomReview>  $reviews
     * @return array<int, list<CustomReviewItem>>
     */
    private function membersOf(Collection $reviews): array
    {
        $grouped = CustomReviewItem::query()
            ->whereIn('custom_review_id', $reviews->pluck('id')->all())
            ->orderBy('added_at')
            ->orderBy('id')
            ->get()
            ->groupBy(fn (CustomReviewItem $item): string => (string) $item->custom_review_id);

        $members = [];

        foreach ($grouped as $reviewId => $items) {
            $members[(int) $reviewId] = array_values($items->all());
        }

        return $members;
    }

    /**
     * The items whose current words one page of records is read against.
     *
     * @param  iterable<Rating|CustomReviewItem>  $rows
     * @return list<array{kind: FeedbackType, identity: string}>
     */
    private function references(iterable $rows): array
    {
        $references = [];

        foreach ($rows as $row) {
            $references[] = ['kind' => $row->kind, 'identity' => $row->item_identity];
        }

        return $references;
    }

    /**
     * The learner's own day of one moment, or nothing when the moment never
     * happened — an unfinished sitting has no finish day to carry.
     */
    private function dayOf(?DateTimeInterface $moment): ?CarbonImmutable
    {
        return $moment instanceof DateTimeInterface ? $this->day->dayOf($moment) : null;
    }
}
