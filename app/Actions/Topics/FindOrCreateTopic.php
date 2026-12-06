<?php

declare(strict_types=1);

namespace App\Actions\Topics;

use App\Models\Topic;
use App\Support\CurrentLearner;
use Illuminate\Database\UniqueConstraintViolationException;

/**
 * Finds the learner's topic with this name, or creates it. Names that differ
 * only by capitalisation or spacing share one record within one learner; the
 * first spelling used is kept as the display name. Two learners may hold the
 * same name without sharing a row.
 */
final class FindOrCreateTopic
{
    public function handle(string $name): Topic
    {
        $learnerId = CurrentLearner::requireId();
        $name = Topic::normalizeName($name);
        $normalized = mb_strtolower($name);

        try {
            return Topic::query()->firstOrCreate(
                ['user_id' => $learnerId, 'normalized_name' => $normalized],
                ['name' => $name],
            );
        } catch (UniqueConstraintViolationException) {
            // Another request created it a moment ago; use that one.
            return Topic::query()
                ->where('user_id', $learnerId)
                ->where('normalized_name', $normalized)
                ->firstOrFail();
        }
    }
}
