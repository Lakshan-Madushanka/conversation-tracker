<?php

declare(strict_types=1);

namespace App\Queries;

use App\Models\PracticeQuestion;
use App\Models\PracticeSession;
use App\Support\SessionExport;
use Generator;
use Illuminate\Database\Eloquent\Builder;

/**
 * Every session the learner has saved, shaped into the rows of a spreadsheet.
 *
 * The export is deliberately wider than any screen: unfinished and archived
 * sessions belong to the learner's history, so they are read too. Nothing here
 * writes — an export copies what is saved and changes none of it.
 *
 * Rows arrive a page at a time, so a long history never has to sit in memory
 * all at once, and no row is ever left out.
 */
final readonly class SessionExportRows
{
    /** Sessions read at a time while the workbook is written. */
    private const int PAGE_SIZE = 100;

    /**
     * One row per saved question, and one for a session that has none, so
     * every session the learner recorded appears in the file. A question whose
     * text is longer than a cell can hold takes the rows below it too.
     *
     * @return Generator<int, array<int, mixed>>
     */
    public function sessionRows(): Generator
    {
        foreach ($this->questions() as [$session, $question]) {
            foreach (SessionExport::sessionRowsFor($session, $question) as $row) {
                yield $row;
            }
        }
    }

    /**
     * One row per entry the learner saved, so a box of any size reaches the
     * file whole instead of crowding into a single cell.
     *
     * @return Generator<int, array<int, mixed>>
     */
    public function feedbackRows(): Generator
    {
        foreach ($this->questions() as [$session, $question]) {
            if ($question === null) {
                continue;
            }

            foreach (SessionExport::feedbackRowsFor($session, $question) as $row) {
                yield $row;
            }
        }
    }

    /**
     * Each saved question in the same order for every sheet, with a session
     * that has none standing in for itself.
     *
     * @return Generator<int, array{0: PracticeSession, 1: PracticeQuestion|null}>
     */
    private function questions(): Generator
    {
        for ($page = 1; ; $page++) {
            $sessions = $this->query()->forPage($page, self::PAGE_SIZE)->get();

            if ($sessions->isEmpty()) {
                break;
            }

            foreach ($sessions as $session) {
                if ($session->questions->isEmpty()) {
                    yield [$session, null];

                    continue;
                }

                foreach ($session->questions as $question) {
                    yield [$session, $question];
                }
            }
        }
    }

    /**
     * How many sessions the file covers. Stated up front in the workbook so the
     * learner can tell a complete export from a partial one.
     */
    public function sessionCount(): int
    {
        return PracticeSession::query()->count();
    }

    /**
     * How many questions the file covers.
     */
    public function questionCount(): int
    {
        return PracticeQuestion::query()->count();
    }

    /**
     * @return Builder<PracticeSession>
     */
    private function query(): Builder
    {
        return PracticeSession::query()
            ->with(['topic', 'questions.feedbackEntries'])
            ->orderBy('session_date')
            ->orderBy('id');
    }
}
