<?php

declare(strict_types=1);

namespace App\Support;

use App\Enums\FeedbackType;
use App\Models\CustomReview;
use App\Models\CustomReviewAttempt;
use App\Models\CustomReviewAttemptItem;
use App\Models\CustomReviewItem;
use App\Models\Rating;
use App\Models\Review;
use App\Models\ReviewItem;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * What the learner's practice history looks like once it is in a spreadsheet:
 * the sittings they rated, the sets they saved, and the attempts they made at
 * those sets.
 *
 * Each sheet keeps to the grain the app uses. A rating belongs to the sitting
 * that recorded it, and the sitting kind says whether it came from the day's
 * suggestion or the learner's own choice — which is not the same thing as a
 * saved custom review, and those rows never mix. A saved set is one row and its
 * members are the rows below it, exactly like a session and its entries.
 *
 * An attempt row is the only place the file quotes the past. Its words come
 * from the snapshot the attempt took, never from whatever the source says now,
 * so a set whose word was edited or deleted still reads as the card the learner
 * actually met.
 *
 * Nothing here touches the database or the file, so the shape of these sheets
 * is one reviewable thing that the query and the writer both read.
 */
final class ReviewExport
{
    /** The words the file uses for a sitting started from the day's suggestion. */
    public const string DAILY_LABEL = 'Daily review';

    /** The words the file uses for a sitting the learner chose themselves. */
    public const string QUICK_LABEL = 'Quick review';

    /** What the file says when a saved set never narrowed its kinds. */
    public const string ALL_KINDS_LABEL = 'All kinds';

    /** The word one snapshot row carries when its source no longer exists. */
    public const string DELETED_LABEL = 'Deleted';

    /**
     * The Review history columns: one rating the learner gave, named by the
     * sitting and the item it belongs to.
     *
     * @return list<string>
     */
    public static function historyHeaders(): array
    {
        return [
            'Review id',
            'Review type',
            'Finished on',
            'Position',
            'Kind',
            'Exercise',
            'Study item id',
            'Item',
            'Rating',
            'Rated on',
            'Part',
        ];
    }

    /**
     * The Custom reviews columns: one saved set each, counted and labelled the
     * way its own page calls it.
     *
     * @return list<string>
     */
    public static function customReviewHeaders(): array
    {
        return [
            'Name',
            'Description',
            'Status',
            'Allowed kinds',
            'Items',
            'Attempts',
            'Created on',
            'Part',
        ];
    }

    /**
     * The Custom review items columns: one member each, named by the set that
     * holds it. Membership is a reference, so the words shown are the item's
     * current ones — what the set would practise next.
     *
     * @return list<string>
     */
    public static function customReviewItemHeaders(): array
    {
        return [
            'Review',
            'Kind',
            'Study item id',
            'Item',
            'Added on',
            'Part',
        ];
    }

    /**
     * The Custom attempts columns: one snapshotted item each, with the attempt
     * that holds it and whatever the learner did with that card.
     *
     * @return list<string>
     */
    public static function attemptHeaders(): array
    {
        return [
            'Review',
            'Attempt',
            'Status',
            'Started on',
            'Finished on',
            'Position',
            'Kind',
            'Exercise',
            'Study item id',
            'Item (as saved then)',
            'Answer (as saved then)',
            'Topic',
            'Session date',
            'Deleted',
            'Rating',
            'Rated on',
            'Skipped on',
            'Part',
        ];
    }

    /**
     * The Review history rows of one rating. The sitting and the item name the
     * row, so a continuing row still says whose rating it is.
     *
     * A rating whose sitting kept no matching item row is still the learner's
     * history and still arrives, with the columns it cannot answer left blank.
     *
     * @return list<array<int, mixed>>
     */
    public static function historyRowsFor(
        Review $review,
        ?ReviewItem $item,
        Rating $rating,
        string $words,
        ?CarbonImmutable $ratedOn,
    ): array {
        return ExportWorkbook::continuingRows([
            $review->id,
            self::sittingLabel($review),
            self::day($review->completed_on),
            $item->position ?? '',
            $rating->kind->exportLabel(),
            self::exerciseLabel($item?->exercise),
            $rating->item_identity,
        ], [
            $words,
            $rating->rating->label(),
            self::day($ratedOn),
        ]);
    }

    /**
     * The Custom reviews rows of one saved set, with how much it holds.
     *
     * @return list<array<int, mixed>>
     */
    public static function customReviewRowsFor(
        CustomReview $review,
        int $itemCount,
        int $attemptCount,
        ?CarbonImmutable $createdOn,
    ): array {
        return ExportWorkbook::continuingRows([
            $review->name,
        ], [
            (string) $review->description,
            $review->status->label(),
            self::allowedKindsLabel($review->allowed_kinds),
            $itemCount,
            $attemptCount,
            self::day($createdOn),
        ]);
    }

    /**
     * The Custom review items rows of one member of a saved set.
     *
     * @return list<array<int, mixed>>
     */
    public static function customReviewItemRowsFor(
        CustomReview $review,
        CustomReviewItem $item,
        string $words,
        ?CarbonImmutable $addedOn,
    ): array {
        return ExportWorkbook::continuingRows([
            $review->name,
            $item->kind->exportLabel(),
            $item->item_identity,
        ], [
            $words,
            self::day($addedOn),
        ]);
    }

    /**
     * The Custom attempts rows of one snapshotted item.
     *
     * Every word here is read off the snapshot: `$item->snapshot_text` and
     * `ReviewExport::snapshotAnswer()` are what the attempt showed, and neither
     * looks at the source the item came from.
     *
     * @return list<array<int, mixed>>
     */
    public static function attemptRowsFor(
        CustomReviewAttempt $attempt,
        CustomReviewAttemptItem $item,
        ?CarbonImmutable $startedOn,
        ?CarbonImmutable $finishedOn,
        ?CarbonImmutable $ratedOn,
        ?CarbonImmutable $skippedOn,
    ): array {
        return ExportWorkbook::continuingRows([
            self::reviewName($attempt),
            $attempt->number ?? '',
            $attempt->status->label(),
            self::day($startedOn),
            self::day($finishedOn),
            $item->position,
            $item->kind->exportLabel(),
            self::exerciseLabel($item->exercise),
            $item->item_identity,
        ], [
            $item->snapshot_text,
            self::snapshotAnswer($item),
            $item->topic,
            self::day($item->session_date),
            $item->is_deleted ? self::DELETED_LABEL : '',
            $item->rating?->label() ?? '',
            self::day($ratedOn),
            self::day($skippedOn),
        ]);
    }

    /**
     * The sitting in the words the learner chose it by, which is never the
     * words a saved custom review is called by.
     */
    public static function sittingLabel(Review $review): string
    {
        return $review->is_custom_review ? self::QUICK_LABEL : self::DAILY_LABEL;
    }

    /**
     * The exercise in the words the review step uses, so the file and the app
     * name the same card the same way. An item with no exercise recorded has
     * nothing to say rather than a guess.
     */
    public static function exerciseLabel(?string $exercise): string
    {
        if ($exercise === null || $exercise === '') {
            return '';
        }

        $kind = ReviewExercises::find($exercise);

        return $kind instanceof ExerciseKind ? $kind->label : $exercise;
    }

    /**
     * The kinds a saved set lets in, in the words the set's own page uses.
     *
     * @param  list<string>|null  $kinds
     */
    public static function allowedKindsLabel(?array $kinds): string
    {
        $allowed = Collection::make($kinds)->filter()->values();

        if ($allowed->isEmpty()) {
            return self::ALL_KINDS_LABEL;
        }

        return $allowed
            ->map(fn (string $kind): string => FeedbackType::tryFrom($kind)?->exportLabel() ?? $kind)
            ->implode(', ');
    }

    /**
     * The back of one snapshotted card, in the shape the exercise gave it.
     *
     * A flashcard shows its meaning, a mistake its correction, a question the
     * natural answer the attempt was holding, and a blank the word it asked
     * for. The card keeps these under different keys because each exercise
     * reads a different part of the item.
     */
    public static function snapshotAnswer(CustomReviewAttemptItem $item): string
    {
        $card = $item->snapshot;

        return match ($item->exercise) {
            'mistake' => self::plain($card['correction_html'] ?? null, $card),
            'say_it_again' => (string) ($card['natural_text'] ?? ''),
            'fill_in_the_blank' => (string) ($card['answer_text'] ?? ''),
            default => (string) ($card['meaning'] ?? ''),
        };
    }

    /**
     * The review a snapshot belongs to, in its own name. A saved set keeps its
     * attempts, so a snapshot always has one to answer to.
     */
    public static function reviewName(CustomReviewAttempt $attempt): string
    {
        return (string) $attempt->review?->name;
    }

    /** One moment as the learner's day, in the form a spreadsheet sorts by. */
    private static function day(?CarbonImmutable $day): string
    {
        return $day?->format('Y-m-d') ?? '';
    }

    /**
     * The saved words behind a snapshot key, which holds markup for the card.
     * A card stored as an array keeps its text beside it, so both are read.
     *
     * @param  array<string, mixed>|null  $card
     */
    private static function snapshot(?array $card, string $key): string
    {
        $value = $card[$key] ?? '';

        return is_string($value) ? $value : '';
    }

    /**
     * One snapshot cell, whether it holds plain text or the markup the card was
     * rendered from.
     *
     * @param  array<string, mixed>  $card
     */
    private static function plain(mixed $html, array $card): string
    {
        if (! is_string($html)) {
            return '';
        }

        $plain = RichText::toPlainText($html);

        return trim($plain) !== '' ? $plain : self::snapshot($card, 'correction_text');
    }
}
