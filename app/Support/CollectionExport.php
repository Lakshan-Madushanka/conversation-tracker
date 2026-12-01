<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\CollectionItemMark;
use App\Models\Notebook;
use App\Models\PracticeFeedbackEntry;
use App\Models\PracticeQuestion;
use App\Models\PracticeSession;
use App\Models\ReviewSchedule;
use App\Models\ReviewSuggestionDecline;

/**
 * One collection in a spreadsheet: a single category of saved item, named by
 * the notebook or session it came from and carrying the study state of that
 * one item.
 *
 * The sheet stays one row per saved entry. The same spelling kept in a session,
 * in one notebook and in another notebook is three items with three identities,
 * so nothing here groups by the words. A long meaning or note continues on the
 * rows below it exactly as it does in the wider export.
 */
final class CollectionExport
{
    /**
     * The Collection items columns, in the order the learner reads them.
     *
     * @return list<string>
     */
    public static function headers(): array
    {
        return [
            'Source',
            'Topic',
            'Session date',
            'Session status',
            'Archived',
            'Question number',
            'Notebook',
            'Kind',
            'Entry',
            'Meaning or correction',
            'Why',
            'Example',
            ...SessionExport::studyHeaders(),
            'Part',
        ];
    }

    /**
     * The rows of one saved entry. A session row names its date, status,
     * archive value and question; a notebook row names its board and leaves the
     * session columns blank, so each source stays recognisable.
     *
     * @param  array<string, array{mark: CollectionItemMark|null, schedule: ReviewSchedule|null, decline: ReviewSuggestionDecline|null}>  $study
     * @return list<array<int, mixed>>
     */
    public static function rowsFor(PracticeFeedbackEntry $entry, array $study = []): array
    {
        // A row has exactly one parent, so the real class of each relation is
        // checked rather than trusting the relation to be loaded. An entry that
        // belongs to a notebook has no question and vice versa.
        $question = $entry->practiceQuestion;
        $session = $question instanceof PracticeQuestion ? $question->practiceSession : null;
        $notebook = $entry->notebook;

        $start = [
            $session instanceof PracticeSession ? 'Session' : 'Notebook',
            $session instanceof PracticeSession
                ? $session->topic->name
                : ($notebook instanceof Notebook ? $notebook->topic->name : ''),
            $session instanceof PracticeSession ? $session->session_date : '',
            $session instanceof PracticeSession ? SessionExport::statusLabel($session) : '',
            $session instanceof PracticeSession ? SessionExport::archivedLabel($session) : '',
            $question instanceof PracticeQuestion ? $question->position : '',
            $notebook instanceof Notebook ? $notebook->name : '',
            $entry->type->exportLabel(),
        ];

        $cells = ExportWorkbook::entryCells($entry);

        return ExportWorkbook::continuingRows($start, [
            $cells['entry'],
            $cells['correction'],
            $cells['why'],
            $cells['example'],
            ...ExportWorkbook::studyCells(
                $entry->collection_key,
                ...ExportWorkbook::stateFor($study, $entry),
            ),
        ]);
    }
}
