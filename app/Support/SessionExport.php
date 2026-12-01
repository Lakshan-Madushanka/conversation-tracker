<?php

declare(strict_types=1);

namespace App\Support;

use App\Enums\FeedbackType;
use App\Models\PracticeFeedbackEntry;
use App\Models\PracticeQuestion;
use App\Models\PracticeSession;
use Illuminate\Support\Collection;

/**
 * What a session export looks like once it is in a spreadsheet: the sheets,
 * their columns, and the plain-text shape of everything the learner saved.
 *
 * The conversation and its entries are kept on separate sheets, one row per
 * saved entry. A question with hundreds of words is normal practice, and a
 * spreadsheet cell cannot hold them all, so nothing is ever merged into one
 * cell to make the file tidier. Text that one cell cannot hold continues on
 * the rows below it, because the learner should never have to edit their own
 * words in order to hand them over.
 *
 * Nothing here touches the database or the file, so the shape of the export is
 * one reviewable thing that the query and the writer both read.
 */
final class SessionExport
{
    /** The sheet that says what the file covers. */
    public const string INFO_SHEET = 'Export info';

    /** The sheet holding one row per question of a session. */
    public const string SESSIONS_SHEET = 'Sessions';

    /** The sheet holding one row per entry the learner saved. */
    public const string FEEDBACK_SHEET = 'Feedback';

    /**
     * The longest text one spreadsheet cell can hold, which is also the size a
     * continuing cell is cut to.
     */
    public const int MAX_CELL_CHARS = 32_767;

    /** The media type a workbook is handed to the browser as. */
    public const string MEDIA_TYPE = 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet';

    /**
     * The Sessions columns: the conversation, as the learner reads it back.
     *
     * @return list<string>
     */
    public static function sessionHeaders(): array
    {
        return [
            'Session date',
            'Topic',
            'Session status',
            'Archived',
            'Question number',
            'Question',
            'Answer',
            'Overall feedback',
            'Part',
        ];
    }

    /**
     * The Feedback columns: one saved entry each, named by the session and
     * question it belongs to.
     *
     * @return list<string>
     */
    public static function feedbackHeaders(): array
    {
        return [
            'Session date',
            'Topic',
            'Question number',
            'Kind',
            'Entry',
            'Meaning or correction',
            'Why',
            'Example',
            'Part',
        ];
    }

    /**
     * The Export info rows: what this file holds, what it leaves out, and how
     * much of it there is. A partial export says so here as well as on screen.
     *
     * @return list<array{0: string, 1: string}>
     */
    public static function infoRows(string $fileName, string $exportedOn, int $sessionCount, int $questionCount): array
    {
        return [
            ['Exported on', $exportedOn],
            ['File', $fileName],
            ['Includes', 'Sessions: topics, dates, statuses, questions, answers and overall feedback. Feedback: every saved mistake, word, phrase, grammar note and natural version, one per row.'],
            ['Not included', 'Notebooks and their study state, review history and custom reviews.'],
            ['Long text', 'A cell longer than a spreadsheet can hold continues on the rows below it, marked in the Part column. Nothing is cut short.'],
            ['Sessions', (string) $sessionCount],
            ['Questions', (string) $questionCount],
        ];
    }

    /**
     * The Sessions rows of one question, more than one only when a cell has to
     * continue. A session without a question still gets a row, so an unfinished
     * session never disappears from the learner's copy.
     *
     * @return list<array<int, mixed>>
     */
    public static function sessionRowsFor(PracticeSession $session, ?PracticeQuestion $question): array
    {
        $start = [
            $session->session_date,
            $session->topic->name,
            self::statusLabel($session),
            self::archivedLabel($session),
            $question->position ?? '',
        ];

        if (! $question instanceof PracticeQuestion) {
            return [$start];
        }

        return self::continuingRows($start, self::questionCells($question));
    }

    /**
     * The Feedback rows of one question: every entry the learner saved, in the
     * order the boxes hold them. Repeated entries stay separate rows because
     * they are separate things the learner wrote down.
     *
     * @return list<array<int, mixed>>
     */
    public static function feedbackRowsFor(PracticeSession $session, PracticeQuestion $question): array
    {
        $start = [
            $session->session_date,
            $session->topic->name,
            $question->position,
        ];

        $rows = [];

        foreach ($question->feedbackEntries as $entry) {
            if ($entry->isBlank()) {
                continue;
            }

            $cells = self::entryCells($entry);

            foreach (self::continuingRows([
                ...$start,
                $entry->type->exportLabel(),
            ], [
                $cells['entry'],
                $cells['correction'],
                $cells['why'],
                $cells['example'],
            ]) as $row) {
                $rows[] = $row;
            }
        }

        return $rows;
    }

    /**
     * How the learner's own sheet describes a session, in the words the app
     * uses on screen.
     */
    public static function statusLabel(PracticeSession $session): string
    {
        return $session->isFinished() ? 'Finished' : 'Unfinished';
    }

    /**
     * Archived sessions are hidden from the Library but kept in the learner's
     * history, so the file says which rows are put away.
     */
    public static function archivedLabel(PracticeSession $session): string
    {
        return $session->isArchived() ? 'Yes' : 'No';
    }

    /**
     * The question, answer and overall feedback of one row.
     *
     * @return list<string>
     */
    private static function questionCells(?PracticeQuestion $question): array
    {
        if (! $question instanceof PracticeQuestion) {
            return [];
        }

        return [
            self::text($question->question_text, $question->question_html),
            self::text($question->answer_text, $question->answer_html),
            self::text((string) $question->feedback_text, $question->feedback_html),
        ];
    }

    /**
     * The four entry columns of one saved row. A mistake keeps the reason, a
     * word or phrase its example, and a note or natural version is its own
     * words alone.
     *
     * @return array{entry: string, correction: string, why: string, example: string}
     */
    private static function entryCells(PracticeFeedbackEntry $entry): array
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
     * The example as the learner wrote it. An older row keeps its example in
     * the markup column only, so both shapes are read.
     */
    private static function example(PracticeFeedbackEntry $entry): string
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
    private static function text(string $plain, ?string $html): string
    {
        return trim($plain) !== '' ? $plain : RichText::toPlainText((string) $html);
    }

    /**
     * The rows of one question or entry. Every cell keeps its own column, the
     * columns that name it are written again on each row so a sorted or filtered
     * sheet still says where the words came from, and a cell too long for one
     * spreadsheet cell carries its next part on the row below.
     *
     * @param  list<mixed>  $start  the columns naming this row's question or entry
     * @param  list<string>  $cells  the cells written beside them, in column order
     * @return list<array<int, mixed>>
     */
    private static function continuingRows(array $start, array $cells): array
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
     * The text of one cell, cut to what a spreadsheet cell holds. Cutting on
     * characters means a saved word is never split in the middle of a letter.
     *
     * @return list<string>
     */
    private static function parts(string $value): array
    {
        if ($value === '') {
            return [''];
        }

        return mb_str_split($value, self::MAX_CELL_CHARS);
    }
}
