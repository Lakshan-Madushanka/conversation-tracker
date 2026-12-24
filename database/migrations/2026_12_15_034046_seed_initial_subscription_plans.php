<?php

use App\Models\PlanFeature;
use App\Models\SubscriptionPlan;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Env;

/**
 * The starter catalogue, recorded in design/features/feature-F17-Premium.md.
 *
 * Every plan arrives deactivated: Premium is offered only once an admin
 * deliberately activates at least one. The Stripe price ids carry over the
 * STRIPE_PRICE_* environment values so an existing setup keeps working.
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        $commonBenefits = [
            'Everything in Free: sessions, notebooks, Collections, and your data export',
            'Smart review & exercises for the words and mistakes you collect',
            'Progress insights with streaks and activity tracking',
            'Guided conversation practice with interactive dialogues',
            'Instant feedback with clear corrections and better phrasing',
            'Conversation topic ideas when you are not sure what to practice',
            'Speak or type your answers, whichever feels comfortable',
            'Smart session notes that turn practice into saved feedback',
            'A face-to-face style speaking partner for natural practice',
            'AI-Assisted Roleplay – Free Template-Based Roleplay Creation',
        ];

        foreach ($commonBenefits as $order => $body) {
            PlanFeature::query()->create([
                'subscription_plan_id' => null,
                'body' => $body,
                'sort_order' => $order,
            ]);
        }

        $plans = [
            [
                'slug' => 'starter',
                'name' => 'Starter',
                'label' => 'Getting started',
                'price_cents' => 500,
                'credits' => 500,
                'credit_value' => '0.01',
                'description' => 'Good for a few guided conversations each month.',
                'stripe_price_id' => Env::get('STRIPE_PRICE_STARTER') ?: null,
                'features' => [
                    '500 practice credits each month',
                    'Worth $0.01 per practice credit',
                    'Light weekly practice to build the habit.',
                    'Review, Progress and upcoming interactive practice',
                ],
            ],
            [
                'slug' => 'plus',
                'name' => 'Plus',
                'label' => 'Regular practice',
                'price_cents' => 1200,
                'credits' => 1500,
                'credit_value' => '0.008',
                'description' => 'Room for regular conversations and topic ideas.',
                'stripe_price_id' => Env::get('STRIPE_PRICE_PLUS') ?: null,
                'features' => [
                    '1,500 practice credits each month',
                    'Worth $0.008 per practice credit',
                    'Steady practice with better value per credit.',
                    'Review, Progress and upcoming interactive practice',
                ],
            ],
            [
                'slug' => 'pro',
                'name' => 'Pro',
                'label' => 'Daily improvement',
                'price_cents' => 2500,
                'credits' => 4000,
                'credit_value' => '0.00625',
                'description' => 'Built for daily practice and lots of feedback.',
                'stripe_price_id' => Env::get('STRIPE_PRICE_PRO') ?: null,
                'features' => [
                    '4,000 practice credits each month',
                    'Worth $0.00625 per practice credit',
                    'Frequent practice with the best value per credit.',
                    'Review, Progress and upcoming interactive practice',
                ],
            ],
        ];

        foreach ($plans as $order => $attributes) {
            $features = $attributes['features'];
            unset($attributes['features']);

            $plan = SubscriptionPlan::query()->create([
                ...$attributes,
                'is_active' => false,
                'sort_order' => $order,
            ]);

            foreach ($features as $featureOrder => $body) {
                PlanFeature::query()->create([
                    'subscription_plan_id' => $plan->id,
                    'body' => $body,
                    'sort_order' => $featureOrder,
                ]);
            }
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        SubscriptionPlan::query()
            ->whereIn('slug', ['starter', 'plus', 'pro'])
            ->get()
            ->each(function (SubscriptionPlan $plan): void {
                $plan->features()->delete();
                $plan->delete();
            });

        PlanFeature::query()->whereNull('subscription_plan_id')->delete();
    }
};
