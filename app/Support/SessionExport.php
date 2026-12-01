<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\CollectionItemMark;
use App\Models\PracticeQuestion;
use App\Models\PracticeSession;
use App\Models\ReviewSchedule;
use App\Models\ReviewSuggestionDecline;

/**
 * What the learner's sessions look like once they are in a spreadsheet: the
 * columns of the Sessions and Feedback sheets, and the plain-text shape of
 * everything saved there.
 *
 * The conversation and its entries are kept on separate sheets, one row per
 * saved entry. Every study item also names itself and carries the marks,
 * schedule and declined suggestion the learner put on that one item, so a word
 * from a session and the same spelling from a notebook stay two rows.
 *
 * Text that one spreadsheet cell cannot hold continues on the rows below it.
 * Nothing here touches the database or the file, so the shape of these sheets
 * is one reviewable thing that the query and the writer both read.
 */
final class SessionExport
{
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
     * The columns every study item carries, wherever it was saved, so a word
     * from a session and a word from a notebook are read the same way.
     *
     * @return list<string>
     */
    public static function studyHeaders(): array
    {
        return [
            'Study item id',
            'Starred',
            'Status',
            'Personal note',
            'Due on',
            'Last rating',
            'Times rated',
            'Declined suggestion',
        ];
    }

    /**
     * The Feedback columns: one saved entry each, named by the session and
     * question it belongs to, and carrying the study state the learner put on
     * that one item.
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
            ...self::studyHeaders(),
            'Part',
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

        return ExportWorkbook::continuingRows($start, self::questionCells($question));
    }

    /**
     * The Feedback rows of one question: every entry the learner saved, in the
     * order the boxes hold them. Repeated entries stay separate rows because
     * they are separate things the learner wrote down.
     *
     * Each row also names the study item it is and carries only the marks,
     * schedule and declined suggestion belonging to that item. `$study` is keyed
     * by kind and scoped identity together, because the same spelling under two
     * kinds is two items.
     *
     * @param  array<string, array{mark: CollectionItemMark|null, schedule: ReviewSchedule|null, decline: ReviewSuggestionDecline|null}>  $study
     * @return list<array<int, mixed>>
     */
    public static function feedbackRowsFor(PracticeSession $session, PracticeQuestion $question, array $study = []): array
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

            $cells = ExportWorkbook::entryCells($entry);

            foreach (ExportWorkbook::continuingRows([
                ...$start,
                $entry->type->exportLabel(),
            ], [
                $cells['entry'],
                $cells['correction'],
                $cells['why'],
                $cells['example'],
                ...ExportWorkbook::studyCells(
                    $entry->collection_key,
                    ...ExportWorkbook::stateFor($study, $entry),
                ),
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
            ExportWorkbook::text($question->question_text, $question->question_html),
            ExportWorkbook::text($question->answer_text, $question->answer_html),
            ExportWorkbook::text((string) $question->feedback_text, $question->feedback_html),
        ];
    }
}
