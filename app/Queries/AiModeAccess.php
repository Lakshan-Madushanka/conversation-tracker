<?php

declare(strict_types=1);

namespace App\Queries;

use App\Enums\AiFeature;
use App\Models\AiModel;
use App\Models\FeatureAiSetting;
use App\Models\User;

/**
 * Whether each AI feature can answer for this learner right now.
 *
 * The editor shows an AI control only when the call behind it would run, so the
 * same three checks the gateway makes before it spends are made here: Premium
 * is open, credits remain, and an admin has pointed the feature at a model that
 * has an active price. A feature missing its price is a setup gap rather than
 * something the learner did wrong, so it is named as its own reason.
 */
final readonly class AiModeAccess
{
    public function __construct(
        private FeatureAiSettings $settings,
        private AiModelCatalog $catalog,
        private CreditBalance $balance,
    ) {}

    /**
     * @return array<string, array{ready: bool, reason: string|null}>
     */
    public function features(User $user): array
    {
        $blocker = $this->blockerFor($user);

        $features = [];

        foreach (AiFeature::cases() as $feature) {
            if ($blocker !== null) {
                $features[$feature->value] = ['ready' => false, 'reason' => $blocker];

                continue;
            }

            $reason = $this->settingBlocker($this->settings->for($feature));

            $features[$feature->value] = [
                'ready' => $reason === null,
                'reason' => $reason,
            ];
        }

        return $features;
    }

    /**
     * What stops every call at once, before any feature is looked at.
     *
     * A learner without Premium is not told about their balance as well: the
     * subscription is the thing to act on.
     */
    public function blockerFor(User $user): ?string
    {
        if (! $user->hasPremiumAccess()) {
            return 'premium_required';
        }

        return $this->balance->hasCredits($user) ? null : 'credits_exhausted';
    }

    /**
     * Why this feature cannot run, or null when it can.
     *
     * The pair must still carry a price today: a model an admin retired is
     * readable history but cannot be billed, so the gateway would refuse it.
     */
    private function settingBlocker(?FeatureAiSetting $setting): ?string
    {
        if (! $setting instanceof FeatureAiSetting) {
            return 'not_configured';
        }

        return $this->catalog->activeFor($setting->provider->value, $setting->model) instanceof AiModel
            ? null
            : 'not_priced';
    }
}
