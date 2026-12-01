<?php

declare(strict_types=1);

namespace App\Support;

use App\Enums\FeedbackType;
use App\Exceptions\SessionExportCellTooLongException;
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
 * cell to make the file tidier.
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

    /** The longest text a spreadsheet cell can hold. */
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
            ['Sessions', (string) $sessionCount],
            ['Questions', (string) $questionCount],
        ];
    }

    /**
     * One Sessions row. A session without a question still gets a row, so an
     * unfinished session never disappears from the learner's copy.
     *
     * @return array<int, mixed>
     */
    public static function sessionRowFor(PracticeSession $session, ?PracticeQuestion $question): array
    {
        $row = [
            $session->session_date,
            self::guard($session->topic->name, 'Topic'),
            self::statusLabel($session),
            self::archivedLabel($session),
            $question->position ?? '',
        ];

        foreach (self::questionCells($question) as $index => $value) {
            $row[] = self::guard($value, self::sessionHeaders()[$index + 5]);
        }

        return $row;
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
            self::guard($session->topic->name, 'Topic'),
            $question->position,
        ];

        $rows = [];

        foreach ($question->feedbackEntries as $entry) {
            if ($entry->isBlank()) {
                continue;
            }

            $cells = self::entryCells($entry);

            $rows[] = [
                ...$start,
                $entry->type->exportLabel(),
                self::guard($cells['entry'], 'Entry'),
                self::guard($cells['correction'], 'Meaning or correction'),
                self::guard($cells['why'], 'Why'),
                self::guard($cells['example'], 'Example'),
            ];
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
     * A cell longer than a spreadsheet can hold fails the export instead of
     * quietly losing the learner's words.
     */
    private static function guard(string $value, string $column): string
    {
        if (mb_strlen($value) > self::MAX_CELL_CHARS) {
            throw SessionExportCellTooLongException::forColumn($column, mb_strlen($value));
        }

        return $value;
    }
}
