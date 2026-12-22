<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\Admin\ApplyAiFeatureDefaults;
use App\Actions\Admin\ChangeAiModelStatus;
use App\Actions\Admin\InsertAiModelRate;
use App\Actions\Admin\TestAiModelConnection;
use App\Actions\Admin\UpdateFeatureAiSetting;
use App\Enums\AiFeature;
use App\Enums\AiProvider;
use App\Enums\AvatarStyle;
use App\Http\Requests\Admin\ApplyAiFeatureDefaultsRequest;
use App\Http\Requests\Admin\ChangeAiModelStatusRequest;
use App\Http\Requests\Admin\InsertAiModelRateRequest;
use App\Http\Requests\Admin\StoreAiModelRequest;
use App\Http\Requests\Admin\TestAiModelRequest;
use App\Http\Requests\Admin\UpdateFeatureAiSettingRequest;
use App\Http\Resources\AiModelResource;
use App\Models\AiModel;
use App\Models\FeatureAiSetting;
use App\Models\User;
use App\Queries\AiModelCatalog;
use App\Queries\AiProviderModels;
use App\Queries\AvatarStyleStatus;
use App\Queries\FeatureAiSettings;
use App\Support\NumericString;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The admin AI settings and pricing screen.
 *
 * An admin points each AI feature at a priced model, bounds its tokens, adds
 * models, and changes rates by inserting a new historical row. Every write is
 * audited with its old and new values and invalidates the cached reads the
 * gateway charges from.
 */
final class AdminAiSettingsController extends Controller
{
    public function __invoke(
        AiModelCatalog $catalog,
        FeatureAiSettings $featureSettings,
        AvatarStyleStatus $avatarStyles,
    ): Response {
        $settings = $featureSettings->all();

        $features = array_map(
            function (AiFeature $feature) use ($settings): array {
                $setting = $settings[$feature->value] ?? null;

                return [
                    'feature' => $feature->value,
                    'label' => $feature->label(),
                    'setting' => $setting instanceof FeatureAiSetting ? [
                        'provider' => $setting->provider->value,
                        'model' => $setting->model,
                        'max_tokens' => $setting->max_tokens,
                        'temperature' => $setting->temperature,
                    ] : null,
                    // The count a call is asked for, shown only for the feature
                    // that counts items. An unconfigured feature still offers its
                    // default, so the first save can change it.
                    'topic_count' => $feature->usesTopicCount()
                        ? ($setting instanceof FeatureAiSetting
                            ? $setting->topicCount()
                            : FeatureAiSetting::DEFAULT_TOPIC_COUNT)
                        : null,
                ];
            },
            AiFeature::cases(),
        );

        $models = array_map(
            function (array $group) use ($settings): array {
                /** @var AiModel $latest */
                $latest = $group['latest'];

                $usedBy = [];

                foreach ($settings as $setting) {
                    if ($setting->provider->value === $latest->provider && $setting->model === $latest->model) {
                        $usedBy[] = $setting->feature->label();
                    }
                }

                return [
                    'key' => $latest->provider.':'.$latest->model,
                    'provider' => $latest->provider,
                    'model' => $latest->model,
                    'display_name' => $latest->display_name,
                    'active' => $group['active'],
                    'used_by' => $usedBy,
                    'latest' => (new AiModelResource($latest))->resolve(),
                    'history' => AiModelResource::collection($group['history'])->resolve(),
                ];
            },
            $catalog->groupedByPair(),
        );

        $selectable = $catalog->selectablePairs()
            ->map(fn (AiModel $row): array => [
                'provider' => $row->provider,
                'model' => $row->model,
                'label' => ($row->display_name ?? $row->model).' · '.$row->provider,
            ])
            ->values()
            ->all();

        return Inertia::render('admin/AiSettings', [
            'features' => $features,
            'models' => array_values($models),
            'selectable' => $selectable,
            'providers' => AiProvider::cases(),
            // Which avatar style an account without its own pick is shown.
            'avatar' => [
                'default' => $avatarStyles->defaultStyle()->value,
                'options' => array_map(
                    fn (AvatarStyle $style): array => [
                        'value' => $style->value,
                        'label' => $style->label(),
                    ],
                    AvatarStyle::cases(),
                ),
            ],
            'status' => session('status'),
        ]);
    }

    public function updateFeatureSetting(
        UpdateFeatureAiSettingRequest $request,
        string $feature,
        UpdateFeatureAiSetting $updateFeatureAiSetting,
    ): RedirectResponse {
        // The parameter is resolved here rather than bound on the route, so a
        // learner reaches the admin gate (and its 403) before any value is
        // interpreted.
        $aiFeature = AiFeature::tryFrom($feature);

        abort_if($aiFeature === null, 404);

        /** @var User $actor */
        $actor = $request->user();

        $updateFeatureAiSetting->handle(
            actor: $actor,
            feature: $aiFeature,
            provider: AiProvider::from($request->string('provider')->toString()),
            model: $request->string('model')->trim()->toString(),
            maxTokens: $request->integer('max_tokens'),
            temperature: $request->filled('temperature') ? $request->float('temperature') : null,
            topicCount: $request->filled('topic_count') ? $request->integer('topic_count') : null,
        );

        return back()->with('status', 'The '.$aiFeature->label().' model is saved.');
    }

    public function applyFeatureDefaults(
        ApplyAiFeatureDefaultsRequest $request,
        ApplyAiFeatureDefaults $applyAiFeatureDefaults,
    ): RedirectResponse {
        /** @var User $actor */
        $actor = $request->user();

        $applyAiFeatureDefaults->handle(
            actor: $actor,
            provider: AiProvider::from($request->string('provider')->toString()),
            model: $request->string('model')->trim()->toString(),
            maxTokens: $request->integer('max_tokens'),
        );

        return back()->with('status', 'The selected model and token limit are applied to every AI feature.');
    }

    public function providerModels(string $provider, AiProviderModels $providerModels): JsonResponse
    {
        try {
            $models = $providerModels->all($provider);
        } catch (ConnectionException|RequestException) {
            return response()->json([
                'message' => 'The provider model catalog could not be reached. Try again.',
            ], 503);
        }

        if ($models === null) {
            return response()->json([
                'message' => 'No model catalog is available for this provider.',
            ], 422);
        }

        return response()->json(['models' => $models]);
    }

    public function testModel(
        TestAiModelRequest $request,
        TestAiModelConnection $testConnection,
    ): JsonResponse {
        $result = $testConnection->handle(
            provider: $request->string('provider')->toString(),
            model: $request->string('model')->trim()->toString(),
        );

        if (! $result['ok']) {
            return response()->json([
                ...$result,
                'errors' => [
                    'model' => [$result['message']],
                ],
            ], 422);
        }

        return response()->json($result);
    }

    public function storeModel(
        StoreAiModelRequest $request,
        InsertAiModelRate $insertAiModelRate,
        AiProviderModels $providerModels,
        TestAiModelConnection $testConnection,
    ): RedirectResponse {
        $provider = $request->string('provider')->toString();
        $model = $request->string('model')->trim()->toString();

        try {
            $catalogModel = $providerModels->find($provider, $model);
        } catch (ConnectionException|RequestException) {
            return back()->withErrors([
                'model' => 'The provider model catalog could not be reached. Try again.',
            ]);
        }

        if ($catalogModel === null) {
            return back()->withErrors([
                'model' => 'Choose a text model from the selected provider.',
            ]);
        }

        if ($catalogModel['input_rate'] === null || $catalogModel['output_rate'] === null) {
            return back()->withErrors([
                'model' => 'This model does not have published input and output rates.',
            ]);
        }

        $testResult = $testConnection->handle($provider, $model);

        if (! $testResult['ok']) {
            return back()->withErrors([
                'model' => $testResult['message'],
            ]);
        }

        /** @var User $actor */
        $actor = $request->user();

        $insertAiModelRate->handle(
            provider: $provider,
            model: $model,
            inputRate: NumericString::of($catalogModel['input_rate']),
            outputRate: NumericString::of($catalogModel['output_rate']),
            cachedInputRate: $catalogModel['cached_input_rate'] === null
                ? null
                : NumericString::of($catalogModel['cached_input_rate']),
            displayName: $catalogModel['name'],
            actor: $actor,
        );

        return back()->with('status', 'The model and its first rate are saved.');
    }

    public function storeRate(
        InsertAiModelRateRequest $request,
        string $model,
        InsertAiModelRate $insertAiModelRate,
    ): RedirectResponse {
        // Resolved after the admin gate, so a learner is refused before any
        // row is looked up.
        $row = AiModel::query()->find($model);

        abort_if($row === null, 404);

        /** @var User $actor */
        $actor = $request->user();

        $insertAiModelRate->handle(
            provider: $row->provider,
            model: $row->model,
            inputRate: NumericString::of($request->string('input_rate')->toString()),
            outputRate: NumericString::of($request->string('output_rate')->toString()),
            cachedInputRate: $request->filled('cached_input_rate')
                ? NumericString::of($request->string('cached_input_rate')->toString())
                : null,
            displayName: $row->display_name,
            actor: $actor,
        );

        return back()->with('status', 'The new rate is saved. Older usage keeps the rate it was charged at.');
    }

    public function updateStatus(
        ChangeAiModelStatusRequest $request,
        string $model,
        ChangeAiModelStatus $changeAiModelStatus,
    ): RedirectResponse {
        $row = AiModel::query()->find($model);

        abort_if($row === null, 404);

        /** @var User $actor */
        $actor = $request->user();

        $changeAiModelStatus->handle($actor, $row, $request->boolean('is_active'));

        return back()->with('status', $request->boolean('is_active')
            ? 'The model is active again.'
            : 'The model is retired and can no longer be selected.');
    }
}
