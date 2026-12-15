<?php

declare(strict_types=1);

namespace App\Actions\Ai;

use App\Models\PracticeQuestion;
use Carbon\CarbonImmutable;

/**
 * Locks the fields the AI just filled on one question.
 *
 * The lock protects the learner from losing an answer they meant to keep: the
 * words are stored as usual and the editor reads them until they are unlocked on
 * purpose. The stamp is its own write because the fill itself travels the normal
 * save path, which knows nothing about where the words came from.
 */
final readonly class LockAiFilledQuestion
{
    public function handle(PracticeQuestion $question): void
    {
        $question->ai_filled_at = CarbonImmutable::now();
        $question->ai_unlocked_at = null;
        $question->save();
    }
}
