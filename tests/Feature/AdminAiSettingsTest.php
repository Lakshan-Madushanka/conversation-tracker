<?php

declare(strict_types=1);

use App\Ai\Agents\MeteredAgent;
use App\Enums\AiFeature;
use App\Models\AiModel;
use App\Models\AuditLog;
use App\Models\CreditGrant;
use App\Models\FeatureAiSetting;
use App\Models\Usage;
use App\Models\User;
use App\Queries\FeatureAiSettings;
use App\Support\AiCallResult;
use App\Support\AiGateway;
use Laravel\Ai\Responses\Data\Meta;
use Laravel\Ai\Responses\Data\TextUsage;
use Laravel\Ai\Responses\TextResponse;

function settingsAnswer(): TextResponse
{
    return new TextResponse(
        'Sure.',
        new TextUsage(10, 10),
        new Meta('gemini', 'gemini-2.5-flash'),
    );
}

it('refuses a guest and a learner, and opens for an admin', function (): void {
    $this->get(route('admin.aiSettings.index'))->assertForbidden();

    $this->actingAs(User::factory()->create())
        ->get(route('admin.aiSettings.index'))
        ->assertForbidden();

    $this->actingAs(User::factory()->admin()->create())
        ->get(route('admin.aiSettings.index'))
        ->assertOk();
});

it('saves a feature setting, invalidates the cache and audits the change', function (): void {
    $admin = User::factory()->admin()->create();
    AiModel::factory()->gemini()->create();

    $this->actingAs($admin)->put(
        route('admin.aiSettings.features.update', AiFeature::TopicSuggestion->value),
        ['provider' => 'gemini', 'model' => 'gemini-2.5-flash', 'max_tokens' => 640, 'temperature' => '0.7'],
    )->assertSessionHasNoErrors()->assertRedirect();

    $setting = FeatureAiSetting::query()->sole();

    expect($setting->feature)->toBe(AiFeature::TopicSuggestion)
        ->and($setting->provider->value)->toBe('gemini')
        ->and($setting->model)->toBe('gemini-2.5-flash')
        ->and($setting->max_tokens)->toBe(640)
        ->and($setting->temperature)->toBe(0.7);

    $audit = AuditLog::query()->where('event', 'ai.feature_setting.updated')->sole();

    expect($audit->causer_id)->toBe($admin->id)
        ->and($audit->attribute_changes['old'])->toBe([])
        ->and($audit->attribute_changes['attributes']['model'])->toBe('gemini-2.5-flash')
        ->and($audit->attribute_changes['attributes']['max_tokens'])->toBe(640);
});

it('refuses to point a feature at a model with no active price', function (): void {
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)->put(
        route('admin.aiSettings.features.update', AiFeature::TopicSuggestion->value),
        ['provider' => 'openai', 'model' => 'unpriced-model', 'max_tokens' => 512],
    )->assertSessionHasErrors('model');

    expect(FeatureAiSetting::query()->count())->toBe(0);
});

it('adds a priced model once and refuses a duplicate pair', function (): void {
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)->post(route('admin.aiSettings.models.store'), [
        'provider' => 'openai',
        'model' => 'gpt-5-nano',
        'display_name' => 'GPT-5 nano',
        'input_rate' => '0.10',
        'output_rate' => '0.80',
    ])->assertSessionHasNoErrors();

    $row = AiModel::query()->sole();

    expect($row->is_active)->toBeTrue()
        ->and($row->input_rate)->toBe('0.10000000');

    expect(AuditLog::query()->where('event', 'ai.model.rate.inserted')->count())->toBe(1);

    $this->actingAs($admin)->post(route('admin.aiSettings.models.store'), [
        'provider' => 'openai',
        'model' => 'gpt-5-nano',
        'input_rate' => '0.10',
        'output_rate' => '0.80',
    ])->assertSessionHasErrors('model');
});

it('changes a rate by inserting a new row and keeping the old one', function (): void {
    $admin = User::factory()->admin()->create();
    $first = AiModel::factory()->create();

    $this->actingAs($admin)->post(route('admin.aiSettings.models.rates.store', $first->id), [
        'input_rate' => '0.30',
        'output_rate' => '2.40',
    ])->assertSessionHasNoErrors();

    $second = AiModel::query()->whereKeyNot($first->id)->sole();

    expect($first->refresh()->input_rate)->toBe('0.25000000')
        ->and($second->input_rate)->toBe('0.30000000')
        ->and($second->model)->toBe($first->model);

    // The same rate again is a no-op row, so it is refused.
    $this->actingAs($admin)->post(route('admin.aiSettings.models.rates.store', $second->id), [
        'input_rate' => '0.30',
        'output_rate' => '2.40',
    ])->assertSessionHasErrors('input_rate');
});

it('retires a pair, refuses while a feature uses it, and reactivates', function (): void {
    $admin = User::factory()->admin()->create();
    $model = AiModel::factory()->create();
    FeatureAiSetting::factory()->forModel($model)->create();

    $this->actingAs($admin)->put(route('admin.aiSettings.models.status.update', $model->id), [
        'is_active' => false,
    ])->assertSessionHasErrors('is_active');

    FeatureAiSetting::query()->delete();
    app(FeatureAiSettings::class)->invalidate();

    $this->actingAs($admin)->put(route('admin.aiSettings.models.status.update', $model->id), [
        'is_active' => false,
    ])->assertSessionHasNoErrors();

    expect($model->refresh()->is_active)->toBeFalse();

    $this->actingAs($admin)->put(route('admin.aiSettings.models.status.update', $model->id), [
        'is_active' => true,
    ])->assertSessionHasNoErrors();

    expect($model->refresh()->is_active)->toBeTrue();
});

it('charges the next call from the newly configured model and token bound', function (): void {
    $admin = User::factory()->admin()->create();
    $gemini = AiModel::factory()->gemini()->create();

    $learner = User::factory()->premium()->create();
    CreditGrant::factory()->for($learner)->trial()->create();

    $this->actingAs($admin)->put(
        route('admin.aiSettings.features.update', AiFeature::RolePlayQuestion->value),
        ['provider' => 'gemini', 'model' => 'gemini-2.5-flash', 'max_tokens' => 320],
    )->assertSessionHasNoErrors();

    MeteredAgent::fake([settingsAnswer()]);

    /** @var AiCallResult $result */
    $result = app(AiGateway::class)->generate(
        $learner,
        AiFeature::RolePlayQuestion,
        'Ask.',
        'Answer.',
    );

    MeteredAgent::assertPrompted(
        fn (object $prompt): bool => $prompt->agent->maxTokens() === 320,
    );

    $usage = Usage::query()->sole();

    expect($result->text)->toBe('Sure.')
        ->and($usage->provider)->toBe('gemini')
        ->and($usage->model)->toBe('gemini-2.5-flash')
        ->and($usage->ai_model_id)->toBe($gemini->id);
});
