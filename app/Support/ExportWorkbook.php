<?php

declare(strict_types=1);

namespace App\Support;

use App\Enums\ExportScope;
use App\Enums\FeedbackType;
use App\Enums\ReviewRating;
use App\Models\CollectionItemMark;
use App\Models\PracticeFeedbackEntry;
use App\Models\ReviewSchedule;
use App\Models\ReviewSuggestionDecline;
use Illuminate\Support\Collection;
use OpenSpout\Common\Entity\Cell;
use OpenSpout\Common\Entity\Cell\StringCell;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;

/**
 * The parts of a workbook that are not one sheet's business: what the file is
 * handed over as, how long one cell can be, how a cell that runs over continues
 * on the rows below, and what the Export info sheet says.
 *
 * Every sheet is built from here so a notebook description and a session answer
 * overflow in exactly the same way, and the columns that name a row are written
 * again on each continuing row. A learner who sorts or filters the file still
 * knows whose words each row is.
 *
 * Nothing here touches the database or the file, so the shape of an export is
 * one reviewable thing that the queries and the writer both read.
 */
final class ExportWorkbook
{
    /** The sheet that says what the file covers. */
    public const string INFO_SHEET = 'Export info';

    /** The sheet holding one row per question of a session. */
    public const string SESSIONS_SHEET = 'Sessions';

    /** The sheet holding one row per entry a session's question saved. */
    public const string FEEDBACK_SHEET = 'Feedback';

    /** The sheet holding one row per notebook the learner named. */
    public const string NOTEBOOKS_SHEET = 'Notebooks';

    /** The sheet holding one row per entry a notebook's board saved. */
    public const string NOTEBOOK_ENTRIES_SHEET = 'Notebook entries';

    /** The sheet holding one row per saved item of one collection. */
    public const string COLLECTION_SHEET = 'Collection items';

    /** The sheet holding one row per rating the learner gave in a sitting. */
    public const string REVIEW_HISTORY_SHEET = 'Review history';

    /** The sheet holding one row per saved custom review. */
    public const string CUSTOM_REVIEWS_SHEET = 'Custom reviews';

    /** The sheet holding one row per member of a saved custom review. */
    public const string CUSTOM_REVIEW_ITEMS_SHEET = 'Custom review items';

    /** The sheet holding one row per snapshotted item inside an attempt. */
    public const string CUSTOM_ATTEMPTS_SHEET = 'Custom attempts';

    /**
     * The longest text one spreadsheet cell can hold, which is also the size a
     * continuing cell is cut to.
     */
    public const int MAX_CELL_CHARS = 32_767;

    /** The media type a workbook is handed to the browser as. */
    public const string MEDIA_TYPE = 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet';

    /**
     * The Export info rows: what this file holds, what it leaves out, and how
     * much of it there is. A partial export says so here as well as on screen.
     *
     * @param  array<string, int|string>  $counts  what the file carried, labelled
     * @return list<array{0: string, 1: string}>
     */
    public static function infoRows(
        ExportScope $scope,
        string $fileName,
        string $exportedOn,
        array $counts,
        bool $includeUnfinished = false,
        bool $includeArchived = false,
    ): array {
        $rows = [
            ['Exported on', $exportedOn],
            ['File', $fileName],
            ['Sessions included', $scope->sessionCoverageLabel($includeUnfinished, $includeArchived)],
            ['Includes', $scope->includes($includeUnfinished, $includeArchived)],
            ['Not included', $scope->notIncluded($includeUnfinished, $includeArchived)],
            ['Long text', 'A cell longer than a spreadsheet can hold continues on the rows below it, marked in the Part column. Nothing is cut short.'],
        ];

        foreach ($counts as $label => $count) {
            $rows[] = [$label, (string) $count];
        }

        return $rows;
    }

    /**
     * One spreadsheet row built cell by cell.
     *
     * A learner's text is always written as literal text. OpenSpout turns any
     * string starting with "=" into a live formula when it is handed a value,
     * which would make a saved word like "=HYPERLINK(...)" run when the file is
     * opened. Building the string cells explicitly keeps every saved word inert
     * while dates, numbers and empty cells keep their own types.
     *
     * @param  array<int, mixed>  $values
     * @param  array<int, Style>  $styles
     */
    public static function row(array $values, array $styles = []): Row
    {
        $cells = [];

        foreach ($values as $index => $value) {
            $style = $styles[$index] ?? null;

            $cells[] = is_string($value) && $value !== ''
                ? new StringCell($value, $style)
                : Cell::fromValue($value, $style);
        }

        return new Row($cells);
    }

    /**
     * The rows of one saved thing. Every cell keeps its own column, the columns
     * that name it are written again on each row, and a cell too long for one
     * spreadsheet cell carries its next part on the row below.
     *
     * @param  list<mixed>  $start  the columns naming this row's session, notebook or entry
     * @param  list<string|int>  $cells  the cells written beside them, in column order
     * @return list<array<int, mixed>>
     */
    public static function continuingRows(array $start, array $cells): array
    {
        $parts = array_map(self::parts(...), $cells);

        // Every cell has at least one part, so a row always exists.
        $count = 1;

        foreach ($parts as $column) {
            $count = max($count, count($column));
        }

        $rows = [];

        for ($index = 0; $index < $count; $index++) {
            $row = $start;

            foreach ($parts as $column) {
                $row[] = $column[$index] ?? '';
            }

            $row[] = $index === 0 ? '' : ($index + 1).' of '.$count;
            $rows[] = $row;
        }

        return $rows;
    }

    /**
     * The four content columns of one saved entry: its own words, its meaning
     * or correction, the reason a mistake was wrong, and its example. A mistake
     * keeps the reason and has no example; a word or phrase is the other way
     * round; a note or natural version is its own words alone.
     *
     * @return array{entry: string, correction: string, why: string, example: string}
     */
    public static function entryCells(PracticeFeedbackEntry $entry): array
    {
        $content = self::text($entry->content_text, $entry->content_html);
        $correction = self::text($entry->correction_text, $entry->correction_html);

        return match ($entry->type) {
            FeedbackType::Mistake => [
                'entry' => $content,
                'correction' => $correction,
                'why' => (string) $entry->reason,
                'example' => '',
            ],
            FeedbackType::Vocabulary,
            FeedbackType::Phrase => [
                'entry' => $content,
                'correction' => $correction,
                'why' => '',
                'example' => self::example($entry),
            ],
            default => [
                'entry' => $content,
                'correction' => '',
                'why' => '',
                'example' => '',
            ],
        };
    }

    /**
     * The columns that say which study item a row is and what the learner made
     * of it. The identity is the item's own scoped key, so the same spelling in
     * a session, a notebook and another notebook reads as three items with three
     * sets of marks. A row with no identity, like a natural version, has nothing
     * to carry and says so by staying empty.
     *
     * @return list<string|int>
     */
    public static function studyCells(
        ?string $identity,
        ?CollectionItemMark $mark = null,
        ?ReviewSchedule $schedule = null,
        ?ReviewSuggestionDecline $decline = null,
    ): array {
        return [
            (string) $identity,
            $mark?->starred === true ? 'Yes' : '',
            $mark?->status?->label() ?? '',
            self::noteText($mark),
            $schedule?->due_on?->format('Y-m-d') ?? '',
            self::ratingLabel($schedule?->last_rating),
            self::rated($schedule),
            $decline?->status->label() ?? '',
        ];
    }

    /**
     * The example as the learner wrote it. An older row keeps its example in
     * the markup column only, so both shapes are read.
     */
    public static function example(PracticeFeedbackEntry $entry): string
    {
        if (trim((string) $entry->example) !== '') {
            return (string) $entry->example;
        }

        $stored = $entry->example_html;

        if (! is_array($stored)) {
            return RichText::toPlainText((string) $stored);
        }

        return Collection::make($stored)
            ->map(fn (array $item): string => self::text($item['text'], $item['html']))
            ->filter(fn (string $line): bool => trim($line) !== '')
            ->implode("\n");
    }

    /**
     * The words the learner saved, without the markup around them.
     */
    public static function text(?string $plain, ?string $html): string
    {
        return trim((string) $plain) !== '' ? (string) $plain : RichText::toPlainText((string) $html);
    }

    /**
     * The study state one saved entry has, pulled from the map the read path
     * built. An entry with no identity has no study state to carry, and an item
     * the learner never marked arrives as three nulls rather than as a guess.
     *
     * @param  array<string, array{mark: CollectionItemMark|null, schedule: ReviewSchedule|null, decline: ReviewSuggestionDecline|null}>  $study
     * @return array{0: CollectionItemMark|null, 1: ReviewSchedule|null, 2: ReviewSuggestionDecline|null}
     */
    public static function stateFor(array $study, PracticeFeedbackEntry $entry): array
    {
        $key = self::studyKey($entry);

        if ($key === null) {
            return [null, null, null];
        }

        $state = $study[$key] ?? null;

        return [
            $state['mark'] ?? null,
            $state['schedule'] ?? null,
            $state['decline'] ?? null,
        ];
    }

    /**
     * The map key for one entry's study item: its kind and its scoped identity
     * together, because the same spelling under two kinds is two items.
     */
    public static function studyKey(PracticeFeedbackEntry $entry): ?string
    {
        $identity = $entry->collection_key;

        return $identity === null || $identity === ''
            ? null
            : $entry->type->value."\u{0}".$identity;
    }

    /** The text of one cell, cut to what a spreadsheet cell holds. */
    private static function noteText(?CollectionItemMark $mark): string
    {
        if (! $mark instanceof CollectionItemMark || ! $mark->hasNotes()) {
            return '';
        }

        return self::text($mark->notes_text, $mark->notes_html);
    }

    /** A rating in the words the learner pressed, rather than the stored key. */
    private static function ratingLabel(?ReviewRating $rating): string
    {
        return $rating?->label() ?? '';
    }

    /**
     * How many times the learner rated the item, as a number so the column can
     * be sorted. An unrated item has no count to carry rather than a zero.
     */
    private static function rated(?ReviewSchedule $schedule): string|int
    {
        return $schedule instanceof ReviewSchedule ? $schedule->rated_count : '';
    }

    /**
     * The text of one cell, cut to what a spreadsheet cell holds. Cutting on
     * characters means a saved word is never split in the middle of a letter.
     *
     * @return list<string|int>
     */
    private static function parts(string|int $value): array
    {
        if ($value === '' || $value === 0) {
            return [is_int($value) ? $value : ''];
        }

        if (is_int($value)) {
            return [$value];
        }

        return mb_str_split($value, self::MAX_CELL_CHARS);
    }
}
