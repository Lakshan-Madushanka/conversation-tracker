<?php

declare(strict_types=1);

namespace App\Actions\Settings;

use App\Enums\AvatarStyle;
use App\Models\Setting;
use App\Support\AvatarPreference;
use App\Support\CurrentLearner;

/**
 * Remembers which avatar this learner wants to speak.
 *
 * One preference row, so a write can never reach learning data. Clearing the
 * choice is not offered: picking the other style is the same one request.
 */
final readonly class UpdateAvatarPreference
{
    public function handle(AvatarStyle $style): void
    {
        Setting::query()->updateOrCreate(
            ['user_id' => CurrentLearner::requireId(), 'key' => AvatarPreference::STYLE_KEY],
            ['value' => $style->value],
        );
    }
}
