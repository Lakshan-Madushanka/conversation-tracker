<?php

declare(strict_types=1);

namespace App\Queries;

use App\Enums\SpeechRate;
use App\Models\Setting;
use App\Support\CurrentLearner;
use App\Support\ReadAloudPreference;

/**
 * The learner's current read-aloud voice and speed.
 *
 * This is a read only: a missing or no-longer-offered value is reported as the
 * safe default rather than written back. The voice is chosen against the
 * provider on the device, so the app stores its id and leaves resolution to
 * the playback contract.
 */
final readonly class ReadAloudPreferenceStatus
{
    /**
     * @return array{voice_id: string|null, rate: float}
     */
    public function current(): array
    {
        $learnerId = CurrentLearner::id();

        $values = $learnerId === null
            ? collect()
            : Setting::query()
                ->ownedBy($learnerId)
                ->whereIn('key', [ReadAloudPreference::VOICE_KEY, ReadAloudPreference::RATE_KEY])
                ->pluck('value', 'key');

        $voiceId = $values->get(ReadAloudPreference::VOICE_KEY);
        $rate = $values->get(ReadAloudPreference::RATE_KEY);

        return [
            'voice_id' => is_string($voiceId) && $voiceId !== '' ? $voiceId : null,
            'rate' => SpeechRate::fromStored(is_string($rate) ? $rate : null)->rate(),
        ];
    }
}
