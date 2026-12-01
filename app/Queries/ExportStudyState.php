<?php

declare(strict_types=1);

namespace App\Queries;

use App\Enums\FeedbackType;
use App\Models\CollectionItemMark;
use App\Models\PracticeFeedbackEntry;
use App\Models\ReviewSchedule;
use App\Models\ReviewSuggestionDecline;
use App\Support\ExportWorkbook;
use Generator;

/**
 * The study state a page of saved entries carries: the star, status and
 * personal note, the next due day, and any suggestion the learner declined.
 *
 * Every item is named by its kind and its scoped identity together, because the
 * same spelling in a session, one notebook and another notebook is three items
 * with three sets of marks. Reading them in a few bounded queries keeps the
 * export whole without one query per saved row.
 *
 * This reads only. An export copies what the learner saved and changes none of
 * it, so a download cannot move a star or a due date.
 */
final readonly class ExportStudyState
{
    /** How many items one query asks about, so a page of any size is read. */
    private const int CHUNK_SIZE = 200;

    /**
     * The study state of every entry handed in, keyed by kind and identity
     * together so the writer can look one row up without guessing. An item the
     * learner never marked, rated or declined has nothing to carry and is left
     * out rather than invented.
     *
     * @param  iterable<PracticeFeedbackEntry>  $entries
     * @return array<string, array{mark: CollectionItemMark|null, schedule: ReviewSchedule|null, decline: ReviewSuggestionDecline|null}>
     */
    public function forEntries(iterable $entries): array
    {
        /** @var array<string, true> $items  each study item on this page, by its key */
        $items = [];
        /** @var array<string, string> $markedBy  each item, by the opaque key its mark is stored under */
        $markedBy = [];
        /** @var array<string, true> $identities  the text each item is named by */
        $identities = [];

        foreach ($entries as $entry) {
            $key = ExportWorkbook::studyKey($entry);

            if ($key === null || isset($items[$key])) {
                continue;
            }

            [$kind, $identity] = explode("\u{0}", $key);
            $items[$key] = true;
            $markedBy[CollectionItemMark::keyFor(FeedbackType::from($kind), $identity)] = $key;
            $identities[$identity] = true;
        }

        if ($items === []) {
            return [];
        }

        $marks = $this->marks($markedBy);
        $schedules = $this->schedules(array_keys($identities));
        $declines = $this->declines(array_keys($identities));
        $state = [];

        foreach (array_keys($items) as $key) {
            $found = [
                'mark' => $marks[$key] ?? null,
                'schedule' => $schedules[$key] ?? null,
                'decline' => $declines[$key] ?? null,
            ];

            if (array_filter($found) !== []) {
                $state[$key] = $found;
            }
        }

        return $state;
    }

    /**
     * The learner's marks, found by the same opaque key the app stores them
     * under. That key already mixes the item's kind with its identity, so it
     * names one item and a star never reaches a different one.
     *
     * @param  array<string, string>  $markedBy  each item, by the key its mark is stored under
     * @return array<string, CollectionItemMark>
     */
    private function marks(array $markedBy): array
    {
        $found = [];

        foreach ($this->chunks(array_keys($markedBy)) as $chunk) {
            foreach (CollectionItemMark::query()->whereIn('item_key', $chunk)->get() as $mark) {
                $item = $markedBy[$mark->item_key] ?? null;

                if ($item !== null) {
                    $found[$item] = $mark;
                }
            }
        }

        return $found;
    }

    /**
     * The next due day of each item the learner has rated.
     *
     * @param  list<string>  $identities
     * @return array<string, ReviewSchedule>
     */
    private function schedules(array $identities): array
    {
        $found = [];

        foreach ($this->chunks($identities) as $chunk) {
            foreach (ReviewSchedule::query()->whereIn('item_identity', $chunk)->get() as $schedule) {
                $found[$schedule->kind->value."\u{0}".$schedule->item_identity] = $schedule;
            }
        }

        return $found;
    }

    /**
     * The status suggestion the learner said "Not now" to.
     *
     * @param  list<string>  $identities
     * @return array<string, ReviewSuggestionDecline>
     */
    private function declines(array $identities): array
    {
        $found = [];

        foreach ($this->chunks($identities) as $chunk) {
            foreach (ReviewSuggestionDecline::query()->whereIn('item_identity', $chunk)->get() as $decline) {
                $found[$decline->kind->value."\u{0}".$decline->item_identity] = $decline;
            }
        }

        return $found;
    }

    /**
     * Items in the number one query can ask about, so a page of any size is
     * read without a limit the learner would never be told about.
     *
     * @param  list<string>  $values
     * @return Generator<int, list<string>>
     */
    private function chunks(array $values): Generator
    {
        yield from array_chunk($values, self::CHUNK_SIZE);
    }
}
