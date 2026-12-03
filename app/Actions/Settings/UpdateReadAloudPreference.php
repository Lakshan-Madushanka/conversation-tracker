<?php

declare(strict_types=1);

namespace App\Actions\Settings;

use App\Enums\SpeechRate;
use App\Models\Setting;
use App\Support\ReadAloudPreference;

/**
 * Remembers the learner's read-aloud voice and speed.
 *
 * Only the two preference rows are written. A null voice means the device
 * chooses International English, or the next best English voice, when it
 * reads; it is not an unavailable voice.
 */
final readonly class UpdateReadAloudPreference
{
    public function handle(?string $voiceId, SpeechRate $rate): void
    {
        Setting::query()->updateOrCreate(
            ['key' => ReadAloudPreference::VOICE_KEY],
            ['value' => $voiceId],
        );

        Setting::query()->updateOrCreate(
            ['key' => ReadAloudPreference::RATE_KEY],
            ['value' => $rate->value],
        );
    }
}
