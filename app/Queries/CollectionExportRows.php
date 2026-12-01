<?php

declare(strict_types=1);

namespace App\Queries;

use App\Enums\FeedbackType;
use App\Models\PracticeFeedbackEntry;
use App\Support\CollectionExport;
use Generator;
use Illuminate\Database\Eloquent\Builder;

/**
 * The saved items of one collection, shaped into the rows of a spreadsheet.
 *
 * Notebook items always belong to the collection. Session items follow the
 * Collections screen by default — only finished, non-archived sessions — and a
 * learner can ask for unfinished sessions, archived sessions, or both. Each
 * option only widens the set; an unchecked option always excludes its state.
 *
 * Items arrive a page at a time, each page with the study state of its own
 * items, so a long collection is exported whole without holding it in memory.
 * Nothing here writes: an export copies what is saved and changes none of it.
 */
final readonly class CollectionExportRows
{
    /** Saved items read at a time while the workbook is written. */
    private const int PAGE_SIZE = 200;

    public function __construct(private ExportStudyState $study = new ExportStudyState) {}

    /**
     * One block of rows per saved item, and the rows below it when a meaning or
     * note is longer than a spreadsheet cell can hold.
     *
     * @return Generator<int, array<int, mixed>>
     */
    public function items(FeedbackType $type, bool $includeUnfinished = false, bool $includeArchived = false): Generator
    {
        for ($page = 1; ; $page++) {
            $entries = $this->query($type, $includeUnfinished, $includeArchived)
                ->forPage($page, self::PAGE_SIZE)
                ->get();

            if ($entries->isEmpty()) {
                break;
            }

            $study = $this->study->forEntries($entries);

            foreach ($entries as $entry) {
                if ($entry->isBlank()) {
                    continue;
                }

                yield from CollectionExport::rowsFor($entry, $study);
            }
        }
    }

    /**
     * How many saved items the file covers, counted by the same predicate the
     * rows are read with so the info sheet never promises a different set.
     */
    public function itemCount(FeedbackType $type, bool $includeUnfinished = false, bool $includeArchived = false): int
    {
        return $this->query($type, $includeUnfinished, $includeArchived)->count();
    }

    /**
     * @return Builder<PracticeFeedbackEntry>
     */
    private function query(FeedbackType $type, bool $includeUnfinished, bool $includeArchived): Builder
    {
        return PracticeFeedbackEntry::query()
            ->where('type', $type->value)
            ->whereNotNull('search_text')
            ->where('search_text', '<>', '')
            ->where(function (Builder $query) use ($includeUnfinished, $includeArchived): void {
                $query->whereNotNull('notebook_id')
                    ->orWhereHas(
                        'practiceQuestion.practiceSession',
                        function (Builder $session) use ($includeUnfinished, $includeArchived): void {
                            if (! $includeUnfinished) {
                                $session->finished();
                            }

                            if (! $includeArchived) {
                                $session->visible();
                            }
                        },
                    );
            })
            ->with([
                'notebook.topic',
                'practiceQuestion.practiceSession.topic',
            ])
            ->orderBy('id');
    }
}
