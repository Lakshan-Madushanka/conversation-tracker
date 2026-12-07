<?php

declare(strict_types=1);

namespace App\Rules;

use App\Models\PracticeSession;
use App\Support\CurrentLearner;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Keeps a bulk action inside the learner's own sessions.
 *
 * An id that exists under another learner refuses the whole request with one
 * calm message, while ids that do not exist pass so the actions can keep
 * reporting them as skipped. The message never says which id was the problem,
 * so a hand-made request learns nothing about another learner's rows.
 */
final readonly class OwnedSessionIds implements ValidationRule
{
    /**
     * @param  Closure(string): mixed  $fail
     */
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_array($value) || $value === []) {
            return;
        }

        $ids = array_map(intval(...), array_filter($value, is_scalar(...)));

        if ($ids === []) {
            return;
        }

        $foreign = PracticeSession::query()
            ->whereIn('id', $ids)
            ->where('user_id', '!=', CurrentLearner::requireId())
            ->exists();

        if ($foreign) {
            $fail('You can only act on your own sessions.');
        }
    }
}
