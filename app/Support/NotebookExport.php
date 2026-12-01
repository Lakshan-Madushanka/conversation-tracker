<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\CollectionItemMark;
use App\Models\Notebook;
use App\Models\ReviewSchedule;
use App\Models\ReviewSuggestionDecline;

/**
 * What the learner's notebooks look like once they are in a spreadsheet: the
 * columns of the Notebooks and Notebook entries sheets, and the rows of one
 * board read the way the learner reads it on screen.
 *
 * A notebook keeps its own sheet because a board is one thing the learner
 * named, while the words on it are many. Each saved word arrives as its own row
 * under the identity it has in Collections, so the same spelling kept in two
 * notebooks, or in a session, stays three items the learner can tell apart.
 *
 * Nothing here touches the database or the file, so the shape of these sheets
 * is one reviewable thing that the query and the writer both read.
 */
final class NotebookExport
{
    /**
     * The Notebooks columns: one row per board, named and counted.
     *
     * @return list<string>
     */
    public static function notebookHeaders(): array
    {
        return [
            'Notebook',
            'Topic',
            'Description',
            'Words',
            'Phrases',
            'Grammar notes',
            'Part',
        ];
    }

    /**
     * The Notebook entries columns: one saved row each, named by the board it
     * belongs to and carrying the study state of that one item. A notebook
     * holds no mistakes, so nothing here asks for a reason column.
     *
     * @return list<string>
     */
    public static function entryHeaders(): array
    {
        return [
            'Notebook',
            'Topic',
            'Kind',
            'Entry',
            'Meaning or correction',
            'Example',
            ...SessionExport::studyHeaders(),
            'Part',
        ];
    }

    /**
     * The Notebooks rows of one board: its name, its shared topic, the
     * description as the learner wrote it, and how much each box holds.
     *
     * @return list<array<int, mixed>>
     */
    public static function notebookRowsFor(Notebook $notebook): array
    {
        $counts = $notebook->counts();

        return ExportWorkbook::continuingRows([
            $notebook->name,
            $notebook->topic->name,
        ], [
            ExportWorkbook::text($notebook->description_text, $notebook->description_html),
            $counts['words'],
            $counts['phrases'],
            $counts['grammar_notes'],
        ]);
    }

    /**
     * The Notebook entries rows of one board, in the order its boxes hold them.
     * Repeated rows stay separate because they are separate things the learner
     * saved, while each carries the identity of the one study item it belongs
     * to, so a star or a schedule attaches to the word it was given to.
     *
     * @param  array<string, array{mark: CollectionItemMark|null, schedule: ReviewSchedule|null, decline: ReviewSuggestionDecline|null}>  $study
     * @return list<array<int, mixed>>
     */
    public static function entryRowsFor(Notebook $notebook, array $study = []): array
    {
        $start = [
            $notebook->name,
            $notebook->topic->name,
        ];

        $rows = [];

        foreach ($notebook->entries as $entry) {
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
}
