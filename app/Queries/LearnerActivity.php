<?php

declare(strict_types=1);

namespace App\Queries;

use App\Models\PracticeQuestion;
use App\Models\Review;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

/**
 * Whether a learner had qualifying daily practice or review on a local day.
 *
 * The two signals are the same ones Progress already uses: a completed
 * practice question (a practice day) and a finished ordinary review holding at
 * least one rating (a daily, Review a bit more or Quick sitting). Saved custom
 * review attempts live in their own tables, so they never count here. Nothing
 * is written; reading this only answers whether a reminder follow-up is due.
 */
final readonly class LearnerActivity
{
    public function hasQualifyingActivityOn(int $userId, string $localDate, string $timezone): bool
    {
        return $this->hasPracticeOn($userId, $localDate, $timezone)
            || $this->hasFinishedReviewOn($userId, $localDate);
    }

    /**
     * Any qualifying activity after the given local day, used to recognise a
     * learner who has already returned before a follow-up becomes due.
     */
    public function hasQualifyingActivityAfter(int $userId, string $localDate, string $timezone): bool
    {
        [, $next] = $this->bounds($localDate, $timezone);

        if ($this->practiceQuery($userId)->where('completed_at', '>=', $next)->exists()) {
            return true;
        }

        return Review::query()
            ->ownedBy($userId)
            ->finishedWithRatings()
            ->whereDate('completed_on', '>', $localDate)
            ->exists();
    }

    private function hasPracticeOn(int $userId, string $localDate, string $timezone): bool
    {
        [$start, $next] = $this->bounds($localDate, $timezone);

        return $this->practiceQuery($userId)
            ->where('completed_at', '>=', $start)
            ->where('completed_at', '<', $next)
            ->exists();
    }

    private function hasFinishedReviewOn(int $userId, string $localDate): bool
    {
        return Review::query()
            ->ownedBy($userId)
            ->finishedWithRatings()
            ->whereDate('completed_on', $localDate)
            ->exists();
    }

    /**
     * @return Builder<PracticeQuestion>
     */
    private function practiceQuery(int $userId): Builder
    {
        return PracticeQuestion::query()
            ->whereNotNull('completed_at')
            ->whereHas(
                'practiceSession',
                fn (Builder $query): Builder => $query->where('user_id', $userId),
            );
    }

    /**
     * The instant a local day starts and the instant the next one starts,
     * converted to the application zone the timestamps are stored in.
     *
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}
     */
    private function bounds(string $localDate, string $timezone): array
    {
        $appTimezone = (string) config('app.timezone', 'UTC');
        $day = CarbonImmutable::parse($localDate, $timezone)->startOfDay();

        return [
            $day->setTimezone($appTimezone),
            $day->addDay()->setTimezone($appTimezone),
        ];
    }
}
