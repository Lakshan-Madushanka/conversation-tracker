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
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;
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

it('provides the latest model id for the status action', function (): void {
    $model = AiModel::factory()->create();

    $this->actingAs(User::factory()->admin()->create())
        ->get(route('admin.aiSettings.index'))
        ->assertInertia(fn (Assert $page): Assert => $page
            ->component('admin/AiSettings')
            ->where('models.0.latest.id', $model->id));
});

it('rebuilds the active model cache when it contains an unexpected value', function (): void {
    AiModel::factory()->create();
    Cache::put('ai-models.active', new stdClass);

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

it('applies a feature model and token limit to every feature while keeping feature-specific settings', function (): void {
    $admin = User::factory()->admin()->create();
    AiModel::factory()->gemini()->create();
    FeatureAiSetting::factory()
        ->feature(AiFeature::TopicSuggestion)
        ->create(['temperature' => 0.4, 'options' => ['topic_count' => 6]]);
    FeatureAiSetting::factory()
        ->feature(AiFeature::RolePlayQuestion)
        ->create(['temperature' => 0.8]);

    app(FeatureAiSettings::class)->all();

    $this->actingAs($admin)->put(route('admin.aiSettings.features.applyDefault'), [
        'provider' => 'gemini',
        'model' => 'gemini-2.5-flash',
        'max_tokens' => 768,
    ])->assertSessionHasNoErrors()->assertRedirect();

    $topics = FeatureAiSetting::query()
        ->where('feature', AiFeature::TopicSuggestion->value)
        ->sole();
    $rolePlay = FeatureAiSetting::query()
        ->where('feature', AiFeature::RolePlayQuestion->value)
        ->sole();

    expect(FeatureAiSetting::query()->count())->toBe(3)
        ->and($topics->provider->value)->toBe('gemini')
        ->and($topics->model)->toBe('gemini-2.5-flash')
        ->and($topics->max_tokens)->toBe(768)
        ->and($topics->temperature)->toBe(0.4)
        ->and($topics->topicCount())->toBe(6)
        ->and($rolePlay->max_tokens)->toBe(768)
        ->and($rolePlay->temperature)->toBe(0.8)
        ->and(app(FeatureAiSettings::class)->for(AiFeature::FeedbackAutofill)?->model)->toBe('gemini-2.5-flash')
        ->and(AuditLog::query()->where('event', 'ai.feature_setting.updated')->count())->toBe(3);
});

it('refuses to apply feature defaults to learners', function (): void {
    AiModel::factory()->create();

    $this->actingAs(User::factory()->create())
        ->put(route('admin.aiSettings.features.applyDefault'), [
            'provider' => 'openai',
            'model' => 'gpt-5-mini',
            'max_tokens' => 1024,
        ])
        ->assertForbidden();

    expect(FeatureAiSetting::query()->count())->toBe(0);
});

it('does not partially apply defaults when the model has no active price', function (): void {
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)->put(route('admin.aiSettings.features.applyDefault'), [
        'provider' => 'openai',
        'model' => 'unpriced-model',
        'max_tokens' => 1024,
    ])->assertSessionHasErrors('model');

    expect(FeatureAiSetting::query()->count())->toBe(0)
        ->and(AuditLog::query()->where('event', 'ai.feature_setting.updated')->count())->toBe(0);
});

it('stores the topic count on the feature that counts, and leaves it off the others', function (): void {
    $admin = User::factory()->admin()->create();
    AiModel::factory()->create();

    $this->actingAs($admin)->put(
        route('admin.aiSettings.features.update', AiFeature::TopicSuggestion->value),
        ['provider' => 'openai', 'model' => 'gpt-5-mini', 'max_tokens' => 512, 'topic_count' => '8'],
    )->assertSessionHasNoErrors();

    $this->actingAs($admin)->put(
        route('admin.aiSettings.features.update', AiFeature::FeedbackAutofill->value),
        ['provider' => 'openai', 'model' => 'gpt-5-mini', 'max_tokens' => 1024, 'topic_count' => '9'],
    )->assertSessionHasNoErrors();

    $topics = FeatureAiSetting::query()->where('feature', AiFeature::TopicSuggestion->value)->sole();
    $autofill = FeatureAiSetting::query()->where('feature', AiFeature::FeedbackAutofill->value)->sole();

    expect($topics->topicCount())->toBe(8)
        ->and($autofill->options)->toBe([])
        ->and($autofill->topicCount())->toBe(FeatureAiSetting::DEFAULT_TOPIC_COUNT);

    $audit = AuditLog::query()
        ->where('event', 'ai.feature_setting.updated')
        ->where('subject_id', $topics->id)
        ->sole();

    expect($audit->attribute_changes['attributes']['options'])->toBe(['topic_count' => 8]);
});

it('returns the topic count to its default when the field is cleared and bounds what is accepted', function (): void {
    $admin = User::factory()->admin()->create();
    AiModel::factory()->create();
    FeatureAiSetting::factory()->feature(AiFeature::TopicSuggestion)
        ->create(['options' => ['topic_count' => 7]]);

    $this->actingAs($admin)->put(
        route('admin.aiSettings.features.update', AiFeature::TopicSuggestion->value),
        ['provider' => 'openai', 'model' => 'gpt-5-mini', 'max_tokens' => 512],
    )->assertSessionHasNoErrors();

    expect(FeatureAiSetting::query()->sole()->topicCount())
        ->toBe(FeatureAiSetting::DEFAULT_TOPIC_COUNT);

    $this->actingAs($admin)->put(
        route('admin.aiSettings.features.update', AiFeature::TopicSuggestion->value),
        ['provider' => 'openai', 'model' => 'gpt-5-mini', 'max_tokens' => 512, 'topic_count' => 40],
    )->assertSessionHasErrors('topic_count');

    expect(FeatureAiSetting::query()->sole()->topicCount())
        ->toBe(FeatureAiSetting::DEFAULT_TOPIC_COUNT);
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

    Http::preventStrayRequests();
    Http::fake([
        'models.dev/experimental/v2.0/providers/google.json' => Http::response([
            'id' => 'google',
            'models' => [
                'gemini-2.5-flash' => [
                    'id' => 'gemini-2.5-flash',
                    'name' => 'Gemini 2.5 Flash',
                    'modalities' => ['input' => ['text'], 'output' => ['text']],
                    'limit' => ['context' => 1048576],
                    'cost' => [
                        'text' => [
                            'input' => ['price' => 0.3, 'cache' => ['read' => 0.03]],
                            'output' => ['price' => 2.5],
                        ],
                    ],
                ],
            ],
        ]),
    ]);

    MeteredAgent::fake([settingsAnswer()]);

    $this->actingAs($admin)->post(route('admin.aiSettings.models.store'), [
        'provider' => 'gemini',
        'model' => 'gemini-2.5-flash',
        'display_name' => 'Untrusted name',
        'input_rate' => '999',
        'output_rate' => '999',
        'cached_input_rate' => '999',
    ])->assertSessionHasNoErrors();

    $row = AiModel::query()->sole();

    expect($row->is_active)->toBeTrue()
        ->and($row->display_name)->toBe('Gemini 2.5 Flash')
        ->and($row->input_rate)->toBe('0.30000000')
        ->and($row->output_rate)->toBe('2.50000000')
        ->and($row->cached_input_rate)->toBe('0.03000000');

    expect(AuditLog::query()->where('event', 'ai.model.rate.inserted')->count())->toBe(1);

    $this->actingAs($admin)->post(route('admin.aiSettings.models.store'), [
        'provider' => 'gemini',
        'model' => 'gemini-2.5-flash',
    ])->assertSessionHasErrors('model');
});

it('lists only text models and maps catalog metadata for the selected provider', function (): void {
    config(['ai.providers' => ['configured-provider' => ['driver' => 'gemini']]]);

    Http::preventStrayRequests();
    Http::fake([
        'models.dev/experimental/v2.0/providers/google.json' => Http::response([
            'id' => 'google',
            'models' => [
                'text-model' => [
                    'id' => 'text-model',
                    'name' => 'Text model',
                    'modalities' => ['input' => ['text', 'image/png'], 'output' => ['text']],
                    'limit' => ['context' => 128000],
                    'cost' => [
                        'text' => [
                            'input' => ['price' => 1.25, 'cache' => ['read' => 0.125]],
                            'output' => ['price' => 5],
                        ],
                    ],
                ],
                'image-model' => [
                    'id' => 'image-model',
                    'modalities' => ['input' => ['text'], 'output' => ['image']],
                ],
            ],
        ]),
    ]);

    $this->actingAs(User::factory()->admin()->create())
        ->getJson(route('admin.aiSettings.providers.models.index', 'gemini'))
        ->assertOk()
        ->assertJsonPath('models.0.id', 'text-model')
        ->assertJsonPath('models.0.name', 'Text model')
        ->assertJsonPath('models.0.input_rate', '1.25')
        ->assertJsonPath('models.0.output_rate', '5')
        ->assertJsonPath('models.0.cached_input_rate', '0.125')
        ->assertJsonPath('models.0.max_tokens', 128000)
        ->assertJsonCount(1, 'models');

    Http::assertSent(fn ($request): bool => $request->url() ===
        'https://models.dev/experimental/v2.0/providers/google.json');
});

it('returns a validation error when a provider has no models catalog', function (): void {
    Http::preventStrayRequests();
    Http::fake([
        'models.dev/experimental/v2.0/providers/google.json' => Http::response([], 404),
    ]);

    $this->actingAs(User::factory()->admin()->create())
        ->getJson(route('admin.aiSettings.providers.models.index', 'gemini'))
        ->assertUnprocessable()
        ->assertJsonPath('message', 'No model catalog is available for this provider.');
});

it('rejects a model id that is not in the selected provider catalog', function (): void {
    Http::preventStrayRequests();
    Http::fake([
        'models.dev/experimental/v2.0/providers/google.json' => Http::response([
            'id' => 'google',
            'models' => [
                'listed-model' => [
                    'id' => 'listed-model',
                    'modalities' => ['input' => ['text'], 'output' => ['text']],
                    'cost' => ['text' => ['input' => ['price' => 1], 'output' => ['price' => 2]]],
                ],
            ],
        ]),
    ]);

    $this->actingAs(User::factory()->admin()->create())
        ->post(route('admin.aiSettings.models.store'), [
            'provider' => 'gemini',
            'model' => 'unlisted-model',
        ])
        ->assertSessionHasErrors('model');

    expect(AiModel::query()->count())->toBe(0);
});

it('rejects a catalog model without published input or output prices', function (): void {
    Http::preventStrayRequests();
    Http::fake([
        'models.dev/experimental/v2.0/providers/google.json' => Http::response([
            'id' => 'google',
            'models' => [
                'unpriced-model' => [
                    'id' => 'unpriced-model',
                    'modalities' => ['input' => ['text'], 'output' => ['text']],
                ],
            ],
        ]),
    ]);

    $this->actingAs(User::factory()->admin()->create())
        ->post(route('admin.aiSettings.models.store'), [
            'provider' => 'gemini',
            'model' => 'unpriced-model',
        ])
        ->assertSessionHasErrors('model');

    expect(AiModel::query()->count())->toBe(0);
});

it('rejects catalog prices outside the supported rate range', function (): void {
    Http::preventStrayRequests();
    Http::fake([
        'models.dev/experimental/v2.0/providers/google.json' => Http::response([
            'id' => 'google',
            'models' => [
                'invalid-rate-model' => [
                    'id' => 'invalid-rate-model',
                    'modalities' => ['input' => ['text'], 'output' => ['text']],
                    'cost' => ['text' => ['input' => ['price' => -1], 'output' => ['price' => 2]]],
                ],
            ],
        ]),
    ]);

    $this->actingAs(User::factory()->admin()->create())
        ->post(route('admin.aiSettings.models.store'), [
            'provider' => 'gemini',
            'model' => 'invalid-rate-model',
        ])
        ->assertSessionHasErrors('model');

    expect(AiModel::query()->count())->toBe(0);
});

it('restricts provider model catalogs to admins', function (): void {
    Http::preventStrayRequests();

    $this->actingAs(User::factory()->create())
        ->getJson(route('admin.aiSettings.providers.models.index', 'gemini'))
        ->assertForbidden();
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

it('tests a model connection and reports success when it responds', function (): void {
    MeteredAgent::fake([settingsAnswer()]);

    $this->actingAs(User::factory()->admin()->create())
        ->postJson(route('admin.aiSettings.models.test'), [
            'provider' => 'gemini',
            'model' => 'gemini-2.5-flash',
        ])
        ->assertOk()
        ->assertJsonPath('ok', true)
        ->assertJsonPath('message', 'Connection successful. The model responded.');

    MeteredAgent::assertPrompted(
        fn (object $prompt): bool => $prompt->agent->maxTokens() === 16,
    );
});

it('reports a failure when a model connection test returns an empty response or fails', function (): void {
    $admin = User::factory()->admin()->create();

    MeteredAgent::fake([
        new TextResponse(
            '   ',
            new TextUsage(1, 0),
            new Meta('gemini', 'gemini-2.5-flash'),
        ),
    ]);

    $this->actingAs($admin)
        ->postJson(route('admin.aiSettings.models.test'), [
            'provider' => 'gemini',
            'model' => 'gemini-2.5-flash',
        ])
        ->assertUnprocessable()
        ->assertJsonPath('ok', false)
        ->assertJsonPath('message', 'The model connected, but returned an empty response.');

    MeteredAgent::fake([
        fn (): never => throw new RuntimeException('API key rejected.'),
    ]);

    $this->actingAs($admin)
        ->postJson(route('admin.aiSettings.models.test'), [
            'provider' => 'gemini',
            'model' => 'gemini-2.5-flash',
        ])
        ->assertUnprocessable()
        ->assertJsonPath('ok', false)
        ->assertJsonPath('message', 'The model connection test failed: API key rejected.');
});

it('refuses to add a priced model when the connection test fails', function (): void {
    $admin = User::factory()->admin()->create();

    Http::preventStrayRequests();
    Http::fake([
        'models.dev/experimental/v2.0/providers/google.json' => Http::response([
            'id' => 'google',
            'models' => [
                'gemini-2.5-flash' => [
                    'id' => 'gemini-2.5-flash',
                    'name' => 'Gemini 2.5 Flash',
                    'modalities' => ['input' => ['text'], 'output' => ['text']],
                    'cost' => [
                        'text' => [
                            'input' => ['price' => 0.3],
                            'output' => ['price' => 2.5],
                        ],
                    ],
                ],
            ],
        ]),
    ]);

    MeteredAgent::fake([
        fn (): never => throw new RuntimeException('Model not reachable.'),
    ]);

    $this->actingAs($admin)
        ->post(route('admin.aiSettings.models.store'), [
            'provider' => 'gemini',
            'model' => 'gemini-2.5-flash',
        ])
        ->assertSessionHasErrors([
            'model' => 'The model connection test failed: Model not reachable.',
        ]);

    expect(AiModel::query()->count())->toBe(0);
});

it('restricts model connection tests to admins', function (): void {
    $this->actingAs(User::factory()->create())
        ->postJson(route('admin.aiSettings.models.test'), [
            'provider' => 'gemini',
            'model' => 'gemini-2.5-flash',
        ])
        ->assertForbidden();
});
