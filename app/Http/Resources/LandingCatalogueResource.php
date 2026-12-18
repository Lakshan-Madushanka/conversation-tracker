<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\PlanFeature;
use App\Models\SubscriptionPlan;
use App\Queries\PlanCatalogue;
use App\Support\Money;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Public catalogue, trial, top-up and media asset metadata for the guest
 * landing page (`/`).
 *
 * Exposes only non-sensitive catalogue configuration so guests see real plan
 * prices and allowances without touching any learner study records.
 */
final class LandingCatalogueResource extends JsonResource
{
    public function __construct(private readonly PlanCatalogue $catalogue)
    {
        parent::__construct(null);
    }

    /**
     * @return array{
     *     offered: bool,
     *     plans: list<array{
     *         value: string,
     *         name: string,
     *         label: string|null,
     *         description: string|null,
     *         price: string,
     *         price_cents: int,
     *         credits: int,
     *         credit_value: string,
     *         configured: bool,
     *         features: list<string>
     *     }>,
     *     common_features: list<string>,
     *     trial: array{days: int, credits: int},
     *     topup: array{price: string, credits: int},
     *     canonical_url: string,
     *     hero_media: array{
     *         has_video: bool,
     *         desktop_mp4: string|null,
     *         mobile_mp4: string|null,
     *         webm: string|null,
     *         vtt: string,
     *         poster: string
     *     }
     * }
     */
    public function toArray(Request $request): array
    {
        $offered = $this->catalogue->offered();

        $desktopMp4 = file_exists(public_path('media/hero-story.mp4'))
            ? '/media/hero-story.mp4'
            : null;
        $mobileMp4 = file_exists(public_path('media/hero-story-mobile.mp4'))
            ? '/media/hero-story-mobile.mp4'
            : null;
        $webm = file_exists(public_path('media/hero-story.webm'))
            ? '/media/hero-story.webm'
            : null;

        return [
            'offered' => $offered,
            'plans' => array_map(
                fn (SubscriptionPlan $plan): array => [
                    'value' => $plan->slug,
                    'name' => $plan->name,
                    'label' => $plan->label,
                    'description' => $plan->description,
                    'price' => $plan->formattedPrice(),
                    'price_cents' => $plan->price_cents,
                    'credits' => $plan->credits,
                    'credit_value' => $plan->credit_value,
                    'configured' => $plan->isConfigured(),
                    'features' => array_values($plan->features
                        ->map(fn (PlanFeature $feature): string => $feature->body)
                        ->all()),
                ],
                array_values($this->catalogue->activePlans()->all()),
            ),
            'common_features' => $this->catalogue->commonBenefitBodies(),
            'trial' => [
                'days' => (int) config('billing.trial.days'),
                'credits' => (int) config('billing.trial.credits'),
            ],
            'topup' => [
                'price' => Money::price((int) config('billing.topup.price_cents')),
                'credits' => (int) config('billing.topup.credits'),
            ],
            'canonical_url' => url('/'),
            'hero_media' => [
                'has_video' => $desktopMp4 !== null || $mobileMp4 !== null || $webm !== null,
                'desktop_mp4' => $desktopMp4,
                'mobile_mp4' => $mobileMp4,
                'webm' => $webm,
                'vtt' => '/media/hero-story.vtt',
                'poster' => '/media/hero-poster.svg',
            ],
        ];
    }
}
