<?php

declare(strict_types=1);

namespace App\Queries;

use App\Enums\FeedbackType;
use App\Models\PracticeFeedbackEntry;
use App\Models\PracticeQuestion;
use Generator;
use Illuminate\Support\Collection;

/**
 * The words each study item has now, for the rows that name an item by its
 * scoped identity rather than holding its text.
 *
 * A review sitting and a saved set's membership both point at items by that
 * identity, which is how the app keeps a word marked, scheduled and grouped.
 * Reading the current words back makes those rows legible in a spreadsheet,
 * where the sheets that carry them are joined by the same id.
 *
 * An identity with nothing behind it arrives blank. That is the honest answer
 * for an item whose last source was deleted, and it is never filled in from a
 * matching spelling somewhere else — the same text in another scope is another
 * item, with its own identity.
 *
 * This reads only.
 */
final readonly class ExportItemWords
{
    /** How many identities one query asks about. */
    private const int CHUNK_SIZE = 200;

    /**
     * The current words of every item handed in, keyed by kind and identity
     * together, because the same spelling under two kinds is two items.
     *
     * @param  iterable<array{kind: FeedbackType, identity: string}>  $items
     * @return array<string, string>
     */
    public function forItems(iterable $items): array
    {
        /** @var array<string, list<string>> $byKind  the identities of each kind */
        $byKind = [];

        foreach ($items as $item) {
            $identity = trim($item['identity']);

            if ($identity === '') {
                continue;
            }

            $byKind[$item['kind']->value][] = $identity;
        }

        $words = $this->entryWords($byKind);

        if (array_key_exists(FeedbackType::Question->value, $byKind)) {
            return [...$words, ...$this->questionWords(
                FeedbackType::Question->value,
                array_values(array_unique($byKind[FeedbackType::Question->value])),
            )];
        }

        return $words;
    }

    /**
     * The words of every saved row whose scoped key is in the list. Several rows
     * can share one key across sessions, which is the point of the key, so the
     * first one read stands for the item.
     *
     * @param  array<string, list<string>>  $byKind
     * @return array<string, string>
     */
    private function entryWords(array $byKind): array
    {
        $identities = [];

        foreach ($byKind as $kind => $values) {
            if ($kind === FeedbackType::Question->value) {
                continue;
            }

            $identities = [...$identities, ...$values];
        }

        $found = [];

        foreach ($this->chunks(array_unique($identities)) as $chunk) {
            $rows = PracticeFeedbackEntry::query()
                ->whereIn('collection_key', $chunk)
                ->orderBy('id')
                ->get(['type', 'collection_key', 'content_text']);

            foreach ($rows as $row) {
                $key = $row->type->value."\u{0}".$row->collection_key;

                if (! array_key_exists($key, $found) && trim((string) $row->content_text) !== '') {
                    $found[$key] = (string) $row->content_text;
                }
            }
        }

        return $found;
    }

    /**
     * The words of the past questions a sitting was built from, which are named
     * by the question's own id rather than a collection key.
     *
     * @param  list<string>  $ids
     * @return array<string, string>
     */
    private function questionWords(string $kind, array $ids): array
    {
        $numbers = Collection::make($ids)
            ->filter(fn (string $id): bool => ctype_digit($id))
            ->map(fn (string $id): int => (int) $id)
            ->unique()
            ->values();

        if ($numbers->isEmpty()) {
            return [];
        }

        $found = [];

        foreach ($this->chunks($numbers->all()) as $chunk) {
            foreach (PracticeQuestion::query()->whereIn('id', $chunk)->orderBy('id')->get() as $question) {
                if (trim((string) $question->question_text) !== '') {
                    $found[$kind."\u{0}".$question->id] = (string) $question->question_text;
                }
            }
        }

        return $found;
    }

    /**
     * Identities in the number one query can ask about, so a sitting of any
     * size is read without a limit the learner would never be told about.
     *
     * @param  array<array-key, string|int>  $values
     * @return Generator<int, list<string|int>>
     */
    private function chunks(array $values): Generator
    {
        yield from array_chunk(array_values($values), self::CHUNK_SIZE);
    }
}
