<?php

declare(strict_types=1);

use App\Enums\AiFeature;
use App\Models\AiModel;
use App\Models\CreditGrant;
use App\Models\FeatureAiSetting;
use App\Models\PracticeSession;
use App\Models\User;
use App\Queries\AiModelCatalog;
use App\Queries\FeatureAiSettings;

/**
 * The editor offers an AI control only for a call the gateway would accept, so
 * these flags are the same checks the gateway makes before it spends.
 *
 * @return array{blocker: string|null, features: array<string, array{ready: bool, reason: string|null}>, plans_url: string}
 */
function aiAvailabilityFor(User $user): array
{
    $session = PracticeSession::factory()->create(['user_id' => $user->id]);

    /** @var array<string, mixed> $page */
    $page = test()->actingAs($user)->get(route('sessions.edit', $session))->assertOk()->viewData('page');

    /** @var array{blocker: string|null, features: array<string, array{ready: bool, reason: string|null}>, plans_url: string} $ai */
    $ai = $page['props']['ai'];

    return $ai;
}

/**
 * The same answer for every feature, which is what the blockers produce.
 *
 * @return array<string, array{ready: bool, reason: string|null}>
 */
function aiExpectation(bool $ready, ?string $reason): array
{
    $expected = [];

    foreach (AiFeature::cases() as $feature) {
        $expected[$feature->value] = ['ready' => $ready, 'reason' => $reason];
    }

    return $expected;
}

it('tells a learner without premium that AI Mode is not theirs, for every feature', function (): void {
    $model = AiModel::factory()->create();

    foreach (AiFeature::cases() as $feature) {
        FeatureAiSetting::factory()->feature($feature)->forModel($model)->create();
    }

    $ai = aiAvailabilityFor(User::factory()->create());

    expect($ai['blocker'])->toBe('premium_required')
        ->and($ai['plans_url'])->toBe(route('plans.index'))
        ->and($ai['features'])->toEqual(aiExpectation(false, 'premium_required'));
});

it('opens every configured feature for a premium learner with credits', function (): void {
    $model = AiModel::factory()->create();
    $user = User::factory()->premium()->create();
    CreditGrant::factory()->for($user)->trial()->create();

    foreach (AiFeature::cases() as $feature) {
        FeatureAiSetting::factory()->feature($feature)->forModel($model)->create();
    }

    $ai = aiAvailabilityFor($user);

    expect($ai['blocker'])->toBeNull()
        ->and($ai['features'])->toEqual(aiExpectation(true, null));
});

it('names the credits as the blocker once they are gone', function (): void {
    $model = AiModel::factory()->create();
    $user = User::factory()->premium()->create();
    $grant = CreditGrant::factory()->for($user)->trial()->create();
    $grant->forceFill(['credits_remaining' => '0.00000000'])->save();

    foreach (AiFeature::cases() as $feature) {
        FeatureAiSetting::factory()->feature($feature)->forModel($model)->create();
    }

    $ai = aiAvailabilityFor($user);

    expect($ai['blocker'])->toBe('credits_exhausted')
        ->and($ai['features'][AiFeature::TopicSuggestion->value]['reason'])->toBe('credits_exhausted');
});

it('names a feature the admin has not configured, and one whose price was retired', function (): void {
    $model = AiModel::factory()->create();
    $user = User::factory()->premium()->create();
    CreditGrant::factory()->for($user)->trial()->create();

    FeatureAiSetting::factory()->feature(AiFeature::TopicSuggestion)->forModel($model)->create();

    expect(aiAvailabilityFor($user)['features'])->toBe([
        AiFeature::TopicSuggestion->value => ['ready' => true, 'reason' => null],
        AiFeature::RolePlayQuestion->value => ['ready' => false, 'reason' => 'not_configured'],
        AiFeature::FeedbackAutofill->value => ['ready' => false, 'reason' => 'not_configured'],
    ]);

    $model->forceFill(['is_active' => false])->save();

    foreach ([FeatureAiSettings::class, AiModelCatalog::class] as $cached) {
        app($cached)->invalidate();
    }

    expect(aiAvailabilityFor($user)['features'][AiFeature::TopicSuggestion->value])
        ->toBe(['ready' => false, 'reason' => 'not_priced']);
});
