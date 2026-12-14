<?php

declare(strict_types=1);

namespace App\Queries;

use App\Enums\AvatarStyle;
use App\Models\Setting;
use App\Models\SystemSetting;
use App\Support\AvatarPreference;
use App\Support\CurrentLearner;

/**
 * Which avatar speaks now, and whether that is the learner's own pick.
 *
 * A read only: a missing or no-longer-offered value is reported as the default
 * it falls back to, never written back. The learner's row wins over the
 * installation default, and no row at all means the admin's choice is used.
 */
final readonly class AvatarStyleStatus
{
    /**
     * @return array{style: string, default_style: string, overridden: bool}
     */
    public function current(): array
    {
        $default = $this->defaultStyle();
        $stored = $this->storedStyle();
        $chosen = AvatarStyle::tryFrom($stored ?? '');

        return [
            'style' => ($chosen ?? $default)->value,
            'default_style' => $default->value,
            'overridden' => $chosen !== null && $chosen !== $default,
        ];
    }

    public function defaultStyle(): AvatarStyle
    {
        $value = SystemSetting::query()->where('key', AvatarPreference::DEFAULT_STYLE_KEY)->value('value');

        return AvatarStyle::fromStored(is_string($value) ? $value : null);
    }

    /**
     * @return string|null null when the learner has never chosen
     */
    private function storedStyle(): ?string
    {
        $learnerId = CurrentLearner::id();

        if ($learnerId === null) {
            return null;
        }

        $value = Setting::query()
            ->ownedBy($learnerId)
            ->where('key', AvatarPreference::STYLE_KEY)
            ->value('value');

        return is_string($value) && $value !== '' ? $value : null;
    }
}
