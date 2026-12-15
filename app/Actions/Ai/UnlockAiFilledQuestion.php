<?php

declare(strict_types=1);

namespace App\Actions\Ai;

use App\Models\PracticeQuestion;
use Carbon\CarbonImmutable;

/**
 * Releases the lock on a question the AI filled.
 *
 * One deliberate action away, after the editor has said what unlocking lets the
 * learner change. The fill stamp stays so the question still reads as AI-written;
 * only the lock lifts.
 */
final readonly class UnlockAiFilledQuestion
{
    public function handle(PracticeQuestion $question): void
    {
        $question->ai_unlocked_at = CarbonImmutable::now();
        $question->save();
    }
}
