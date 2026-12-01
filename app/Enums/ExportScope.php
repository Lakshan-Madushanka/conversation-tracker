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
 * the review history it has not reached yet.
 */
enum ExportScope: string
{
    /** Sessions and notebooks, with the learner's study state on each item. */
    case AllData = 'all_data';

    /** The learner's practice sessions alone. */
    case SessionsOnly = 'sessions_only';

    /** Whether this scope is the one that promises the learner everything. */
    public function isAllData(): bool
    {
        return $this === self::AllData;
    }

    /** Whether the notebook sheets belong in the workbook. */
    public function includesNotebooks(): bool
    {
        return $this === self::AllData;
    }

    /** The words the download is named by, so two scopes never share a file name. */
    public function fileStem(): string
    {
        return match ($this) {
            self::AllData => 'all-data',
            self::SessionsOnly => 'sessions',
        };
    }

    /** The words the screen offers this scope as a choice. */
    public function label(): string
    {
        return match ($this) {
            self::AllData => 'All my data',
            self::SessionsOnly => 'Sessions only',
        };
    }

    /**
     * What this scope promises the learner, written for the Export info sheet
     * and mirrored on screen before the download. A scope is only honest if the
     * file says the same thing the button did.
     */
    public function includes(): string
    {
        return match ($this) {
            self::SessionsOnly => 'Sessions: topics, dates, statuses, questions, answers and overall feedback. Feedback: every saved mistake, word, phrase, grammar note and natural version, one per row.',
            self::AllData => 'All data: sessions with their topics, dates, statuses, questions, answers and saved feedback, and notebooks with their topics, descriptions and saved words, phrases and grammar notes. Each study item also carries your star, status and personal note, its review schedule, and any suggestion you declined. Review history adds every sitting you rated, your saved custom reviews and their members, and each attempt with the snapshot it started from.',
        };
    }

    /** What this scope leaves out, named rather than hinted at. */
    public function notIncluded(): string
    {
        return match ($this) {
            self::SessionsOnly => 'Notebooks and their study state, review history and custom reviews.',
            self::AllData => 'Your app settings, which are not part of your saved learning data.',
        };
    }

    /**
     * The name the learner finds the file by in their downloads, carrying the
     * day it was made.
     */
    public function fileName(string $day): string
    {
        return 'spoken-english-'.$this->fileStem().'-'.$day.'.xlsx';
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
}
