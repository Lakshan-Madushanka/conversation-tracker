<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * How much of the learner's saving one download covers.
 *
 * The scope is part of the file the learner keeps, not just of the screen: the
 * name they see in their downloads and the Export info sheet inside it both say
 * which of these it was. A partial export has to be recognisable later, when
 * the learner is choosing which copy to trust, so nothing here is implied —
 * `sessions_only` never carries notebooks, and `all_data` never claims to hold
 * something it has not reached.
 *
 * The four collection scopes follow the Collections tab: one category of saved
 * item, from notebooks and from sessions. Unfinished and archived sessions are
 * excluded by default, because the Collections screen excludes them too, and a
 * learner can ask for either state explicitly.
 */
enum ExportScope: string
{
    /** Sessions and notebooks, with the learner's study state on each item. */
    case AllData = 'all_data';

    /** The learner's practice sessions alone. */
    case SessionsOnly = 'sessions_only';

    /** The learner's saved vocabulary, wherever they saved it. */
    case Vocabulary = 'vocabulary';

    /** The learner's saved phrases, wherever they saved them. */
    case Phrases = 'phrases';

    /** The learner's saved grammar notes, wherever they saved them. */
    case GrammarNotes = 'grammar_notes';

    /** The learner's saved mistakes, wherever they saved them. */
    case Mistakes = 'mistakes';

    /** Whether this scope is the one that promises the learner everything. */
    public function isAllData(): bool
    {
        return $this === self::AllData;
    }

    /** Whether this scope is one category of saved item. */
    public function isCollection(): bool
    {
        return $this->collectionTab() instanceof CollectionTab;
    }

    /** The Collections tab this scope mirrors, or null for a wider export. */
    public function collectionTab(): ?CollectionTab
    {
        return match ($this) {
            self::Vocabulary => CollectionTab::Vocabulary,
            self::Phrases => CollectionTab::Phrases,
            self::GrammarNotes => CollectionTab::Grammar,
            self::Mistakes => CollectionTab::Mistakes,
            default => null,
        };
    }

    /**
     * Whether the session-state options apply. A collection can leave out
     * unfinished or archived sessions; the wider scopes already carry every
     * session, so asking there would say nothing.
     */
    public function supportsSessionStateOptions(): bool
    {
        return $this->isCollection();
    }

    /** Whether the notebook sheets belong in the workbook. */
    public function includesNotebookSheets(): bool
    {
        return $this === self::AllData;
    }

    /**
     * The words the download is named by, so two scopes never share a file name.
     */
    public function fileStem(): string
    {
        return match ($this) {
            self::AllData => 'all-data',
            self::SessionsOnly => 'sessions',
            self::Vocabulary => 'vocabulary',
            self::Phrases => 'phrases',
            self::GrammarNotes => 'grammar-notes',
            self::Mistakes => 'mistakes',
        };
    }

    /** The words the screen offers this scope as a choice. */
    public function label(): string
    {
        return match ($this) {
            self::AllData => 'All my data',
            self::SessionsOnly => 'Sessions only',
            self::Vocabulary => CollectionTab::Vocabulary->label(),
            self::Phrases => CollectionTab::Phrases->label(),
            self::GrammarNotes => CollectionTab::Grammar->label(),
            self::Mistakes => CollectionTab::Mistakes->label(),
        };
    }

    /**
     * The heading a scope is offered under, so a learner can see which choices
     * are full backups and which narrow the file to one category.
     */
    public function group(): string
    {
        return match ($this) {
            self::AllData => 'Full backup',
            self::SessionsOnly => 'Sessions',
            default => 'One collection',
        };
    }

    /**
     * What this scope promises the learner, written for the Export info sheet
     * and mirrored on screen before the download. A scope is only honest if the
     * file says the same thing the button did.
     *
     * @return array{included: list<string>, omitted: list<string>}
     */
    public function coverage(bool $includeUnfinished = false, bool $includeArchived = false): array
    {
        return match ($this) {
            self::AllData => [
                'included' => [
                    'Every practice session, including unfinished and archived ones, with its topic, date, status, questions, answers and overall feedback.',
                    'Every notebook, with its topic, description and saved words, phrases and grammar notes.',
                    "Each saved item's Study item id, star, status, personal note, next due day, rating summary and any declined suggestion.",
                    'Review history: every rated daily or quick sitting, with the item and the day.',
                    'Every saved custom review, its status and members, and each attempt with the snapshot it started from, including items whose source was deleted.',
                ],
                'omitted' => [
                    'Your app settings, which are not part of your saved learning data.',
                ],
            ],
            self::SessionsOnly => [
                'included' => [
                    'Every practice session, including unfinished and archived ones, with its topic, date, status, questions, answers and overall feedback.',
                    'Every mistake, word, phrase, grammar note and natural version saved in a session, one per row, with its study state.',
                ],
                'omitted' => [
                    'Notebooks and the study state saved on them.',
                    'Review history and custom reviews.',
                ],
            ],
            default => $this->collectionCoverage($includeUnfinished, $includeArchived),
        };
    }

    /**
     * Every coverage variant one scope can write, keyed by the session states
     * the learner chose. The screen reads this map, so the copy on the panel and
     * the copy in the workbook come from one place and cannot drift.
     *
     * @return array<string, array{included: list<string>, omitted: list<string>}>
     */
    public function coverageByState(): array
    {
        if (! $this->isCollection()) {
            return ['none' => $this->coverage()];
        }

        $variants = [];

        foreach ([false, true] as $includeUnfinished) {
            foreach ([false, true] as $includeArchived) {
                $variants[self::stateKey($includeUnfinished, $includeArchived)] = $this->coverage(
                    includeUnfinished: $includeUnfinished,
                    includeArchived: $includeArchived,
                );
            }
        }

        return $variants;
    }

    /**
     * The name of one session-state combination, shared by the coverage map and
     * the screen that picks a variant from it.
     */
    public static function stateKey(bool $includeUnfinished, bool $includeArchived): string
    {
        return match (true) {
            $includeUnfinished && $includeArchived => 'both',
            $includeUnfinished => 'unfinished',
            $includeArchived => 'archived',
            default => 'none',
        };
    }

    /**
     * How the chosen session states read back, both on the panel and in the
     * Export info sheet.
     */
    public function sessionCoverageLabel(bool $includeUnfinished = false, bool $includeArchived = false): string
    {
        if (! $this->supportsSessionStateOptions()) {
            return 'All sessions, including unfinished and archived';
        }

        return match (self::stateKey($includeUnfinished, $includeArchived)) {
            'unfinished' => 'Finished and unfinished sessions; archived excluded',
            'archived' => 'Finished sessions, including archived; unfinished excluded',
            'both' => 'All sessions, including unfinished and archived',
            default => 'Finished, non-archived sessions only',
        };
    }

    /**
     * The name the learner finds the file by in their downloads, carrying the
     * day it was made and the session states they asked for.
     */
    public function fileName(string $day, bool $includeUnfinished = false, bool $includeArchived = false): string
    {
        return 'spoken-english-'.$this->fileStem().$this->sessionSuffix($includeUnfinished, $includeArchived).'-'.$day.'.xlsx';
    }

    /**
     * The coverage lines joined into the one sentence the Export info sheet
     * carries, so the file and the screen cannot say different things.
     */
    public function includes(bool $includeUnfinished = false, bool $includeArchived = false): string
    {
        return implode(' ', $this->coverage($includeUnfinished, $includeArchived)['included']);
    }

    /** What this scope leaves out, named rather than hinted at. */
    public function notIncluded(bool $includeUnfinished = false, bool $includeArchived = false): string
    {
        return implode(' ', $this->coverage($includeUnfinished, $includeArchived)['omitted']);
    }

    /**
     * What the download accepts from the screen. An unknown value is refused
     * rather than guessed at, because a learner who asked for one thing and got
     * another has no way to notice from a spreadsheet.
     *
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(fn (self $scope): string => $scope->value, self::cases());
    }

    /**
     * The copy for one collection, composed from its base and the session
     * states the learner turned on. Each state adds what it brings and removes
     * the omission line that no longer applies.
     *
     * @return array{included: list<string>, omitted: list<string>}
     */
    private function collectionCoverage(bool $includeUnfinished, bool $includeArchived): array
    {
        $included = [
            'Every item in '.$this->label().' saved in a notebook, or in a finished, non-archived session — the items Collections shows.',
            'Its source, session status, archived value, meaning or correction, example, Study item id, star, status, personal note, schedule and declined suggestion.',
        ];

        if ($includeUnfinished) {
            $included[] = 'Items from unfinished sessions, marked Unfinished in the Session status column.';
        }

        if ($includeArchived) {
            $included[] = 'Items from archived sessions, marked Yes in the Archived column.';
        }

        $omitted = [
            'The other three collections.',
            'Sessions, notebooks, review history and custom reviews.',
        ];

        if (! $includeUnfinished && ! $includeArchived) {
            $omitted[] = 'Items from unfinished and archived sessions. Turn on either session option above to keep them.';
        } elseif (! $includeUnfinished) {
            $omitted[] = 'Items from unfinished sessions.';
        } elseif (! $includeArchived) {
            $omitted[] = 'Items from archived sessions.';
        }

        return ['included' => $included, 'omitted' => $omitted];
    }

    /** The suffix the session states add to the file stem, if any. */
    private function sessionSuffix(bool $includeUnfinished, bool $includeArchived): string
    {
        if (! $this->supportsSessionStateOptions()) {
            return '';
        }

        return match (self::stateKey($includeUnfinished, $includeArchived)) {
            'unfinished' => '-with-unfinished',
            'archived' => '-with-archived',
            'both' => '-with-unfinished-and-archived',
            default => '',
        };
    }
}
