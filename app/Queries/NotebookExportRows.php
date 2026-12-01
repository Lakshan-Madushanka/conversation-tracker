<?php

declare(strict_types=1);

namespace App\Queries;

use App\Models\CollectionItemMark;
use App\Models\Notebook;
use App\Models\PracticeFeedbackEntry;
use App\Models\ReviewSchedule;
use App\Models\ReviewSuggestionDecline;
use App\Support\NotebookExport;
use Generator;
use Illuminate\Database\Eloquent\Builder;

/**
 * Every notebook the learner named, shaped into the rows of a spreadsheet.
 *
 * A notebook's whole board is exported, not only the boards shown on screen,
 * because a backup is the learner's copy of what they saved. Nothing here
 * writes: an export reads and never practises, scores or reschedules.
 *
 * Boards arrive a page at a time, each with the study state of the words on it,
 * so a long library is exported whole without holding it in memory at once.
 */
final readonly class NotebookExportRows
{
    /** Notebooks read at a time while the workbook is written. */
    private const int PAGE_SIZE = 50;

    public function __construct(private ExportStudyState $study = new ExportStudyState) {}

    /**
     * One row per notebook, named and counted, and the rows below it when its
     * description is longer than a spreadsheet cell can hold.
     *
     * @return Generator<int, array<int, mixed>>
     */
    public function notebookRows(): Generator
    {
        foreach ($this->pages() as [$notebooks]) {
            foreach ($notebooks as $notebook) {
                yield from NotebookExport::notebookRowsFor($notebook);
            }
        }
    }

    /**
     * One row per entry the learner saved on a board, each carrying the study
     * state of its own scoped item.
     *
     * @return Generator<int, array<int, mixed>>
     */
    public function entryRows(): Generator
    {
        foreach ($this->pages() as [$notebooks, $study]) {
            foreach ($notebooks as $notebook) {
                yield from NotebookExport::entryRowsFor($notebook, $study);
            }
        }
    }

    /**
     * How many notebooks the file covers, stated up front so the learner can
     * tell a complete export from a partial one.
     */
    public function notebookCount(): int
    {
        return Notebook::query()->count();
    }

    /**
     * How many saved rows the boards hold. A row counts when it holds words,
     * which is the same rule the sheet reads it by, so a stray empty row is
     * neither written nor promised.
     */
    public function entryCount(): int
    {
        return PracticeFeedbackEntry::query()
            ->whereNotNull('notebook_id')
            ->where('search_text', '<>', '')
            ->count();
    }

    /**
     * The notebooks of one page, in the order the learner would look for them,
     * beside the study state of the entries that page holds.
     *
     * @return Generator<int, array{0: array<int, Notebook>, 1: array<string, array{mark: CollectionItemMark|null, schedule: ReviewSchedule|null, decline: ReviewSuggestionDecline|null}>}>
     */
    private function pages(): Generator
    {
        for ($page = 1; ; $page++) {
            $notebooks = $this->query()->forPage($page, self::PAGE_SIZE)->get();

            if ($notebooks->isEmpty()) {
                break;
            }

            $entries = [];

            foreach ($notebooks as $notebook) {
                foreach ($notebook->entries as $entry) {
                    $entries[] = $entry;
                }
            }

            yield [$notebooks->all(), $this->study->forEntries($entries)];
        }
    }

    /**
     * @return Builder<Notebook>
     */
    private function query(): Builder
    {
        return Notebook::query()
            ->with(['topic', 'entries'])
            ->orderBy('name')
            ->orderBy('id');
    }
}
