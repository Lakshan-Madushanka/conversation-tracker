<?php

declare(strict_types=1);

namespace App\Queries;

use App\Models\PracticeSession;
use App\Support\SessionDeletionEffect;
use Carbon\CarbonImmutable;

/**
 * What deleting one session would do, worked out without changing anything.
 *
 * The same answer is used for the warning, for checking a confirmation is not
 * stale, and (after the rows are gone) to know what progress should now show.
 */
final readonly class SessionDeletionPreview
{
    public function __construct(private ProgressAggregate $aggregate) {}

    public function for(
        PracticeSession $session,
        string $timezone,
        ?CarbonImmutable $now = null,
    ): SessionDeletionEffect {
        $session->loadMissing(['topic', 'questions.feedbackEntries']);

        $now ??= CarbonImmutable::now($timezone);

        return new SessionDeletionEffect(
            session: $session,
            counts: $session->counts(),
            before: $this->aggregate->numbers($timezone, $now),
            after: $this->aggregate->numbers($timezone, $now, [$session->id]),
            timezone: $timezone,
        );
    }
}
