<?php

declare(strict_types=1);

namespace App\Support;

use App\Actions\Billing\DrawCredits;
use App\Ai\Agents\MeteredAgent;
use App\Ai\Agents\MeteredStructuredAgent;
use App\Enums\AiFeature;
use App\Enums\CreditGrantType;
use App\Exceptions\AiAccessExpiredException;
use App\Exceptions\AiCreditsExhaustedException;
use App\Models\AiModel;
use App\Models\CreditGrant;
use App\Models\FeatureAiSetting;
use App\Models\User;
use App\Queries\AiModelCatalog;
use App\Queries\CreditBalance;
use App\Queries\FeatureAiSettings;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Ai\Responses\AgentResponse;
use Laravel\Ai\Responses\StructuredAgentResponse;
use RuntimeException;

/**
 * The one door every paid AI call walks through.
 *
 * No feature may call the AI SDK directly: this checks access and balance,
 * resolves the admin-configured model and bounds for the feature, asks the
 * provider through the Laravel AI SDK, and records one usage row with the
 * true cost and the credits drawn.
 * A failed provider call throws before anything is written, so the learner is
 * never charged for an answer that never arrived. A call that started with
 * credits is allowed to finish; its true cost is recorded even when it
 * overshoots, and the displayed balance clamps at zero.
 *
 * Both shapes of call — prose and structured JSON — pay the same way, so the
 * metering lives here once and the two public methods differ only in the agent
 * they hand the provider.
 */
final readonly class AiGateway
{
    public function __construct(
        private CreditBalance $balance,
        private DrawCredits $drawCredits,
        private FeatureAiSettings $featureSettings,
        private AiModelCatalog $catalog,
    ) {}

    public function generate(
        User $user,
        AiFeature $feature,
        string $instructions,
        string $prompt,
        ?int $maxTokens = null,
    ): AiCallResult {
        $setting = $this->spendableSettingFor($user, $feature);
        $model = $this->pricedModelFor($setting);

        $response = MeteredAgent::make(
            agentInstructions: $instructions,
            tokenLimit: $maxTokens ?? $setting->max_tokens,
            temperature: $setting->temperature,
        )->prompt($prompt, provider: $model->provider, model: $model->model);

        $cost = $this->charge($user, $feature, $model, $response);

        return new AiCallResult(
            text: $response->text,
            inputTokens: $response->usage->inputTokens,
            outputTokens: $response->usage->outputTokens,
            creditsUsed: $cost['credits_used'],
            usageId: $cost['usage_id'],
        );
    }

    /**
     * Ask for an answer the app can act on rather than read.
     *
     * The schema is the caller's, because each feature knows the shape it
     * needs; the gateway only guarantees the call was paid for. A provider that
     * answers with nothing usable still costs what it cost — the tokens were
     * spent — so the caller decides what to do about the unusable answer.
     *
     * @param  Closure(JsonSchema): array<string, Type>  $schema
     */
    public function generateStructured(
        User $user,
        AiFeature $feature,
        string $instructions,
        string $prompt,
        Closure $schema,
        ?int $maxTokens = null,
    ): AiStructuredResult {
        $setting = $this->spendableSettingFor($user, $feature);
        $model = $this->pricedModelFor($setting);

        /** @var AgentResponse $response */
        $response = MeteredStructuredAgent::make(
            agentInstructions: $instructions,
            schema: $schema,
            tokenLimit: $maxTokens ?? $setting->max_tokens,
            temperature: $setting->temperature,
        )->prompt($prompt, provider: $model->provider, model: $model->model);

        // A faked prompt, or a provider that ignored the schema, hands back plain
        // text, so the shape is checked before anything is read from it.
        if (! $response instanceof StructuredAgentResponse) {
            throw new RuntimeException('The AI provider did not answer in the requested shape.');
        }

        $cost = $this->charge($user, $feature, $model, $response);

        return new AiStructuredResult(
            data: $response->structured,
            inputTokens: $response->usage->inputTokens,
            outputTokens: $response->usage->outputTokens,
            creditsUsed: $cost['credits_used'],
            usageId: $cost['usage_id'],
        );
    }

    /**
     * The feature's settings, once Premium is open and credits remain.
     *
     * The order is deliberate: access and configuration are refused before a
     * single token is asked for, so a learner who cannot pay never reaches the
     * provider.
     */
    private function spendableSettingFor(User $user, AiFeature $feature): FeatureAiSetting
    {
        if (! $user->hasPremiumAccess()) {
            throw new AiAccessExpiredException;
        }

        $setting = $this->featureSettings->for($feature);

        if (! $setting instanceof FeatureAiSetting) {
            throw new RuntimeException("No AI model is configured for the {$feature->value} feature yet.");
        }

        if (! $this->balance->hasCredits($user)) {
            throw new AiCreditsExhaustedException;
        }

        return $setting;
    }

    /** The priced row the call charges from, so an unpriced pair never runs. */
    private function pricedModelFor(FeatureAiSetting $setting): AiModel
    {
        $model = $this->catalog->activeFor($setting->provider->value, $setting->model);

        if (! $model instanceof AiModel) {
            throw new RuntimeException('The configured AI model has no active price.');
        }

        return $model;
    }

    /**
     * Record the true cost of a call that arrived and draw the credits.
     *
     * @return array{credits_used: string, usage_id: int}
     */
    private function charge(User $user, AiFeature $feature, AiModel $model, AgentResponse $response): array
    {
        $cost = CreditCostCalculator::calculate(
            inputTokens: $response->usage->inputTokens,
            outputTokens: $response->usage->outputTokens,
            inputRatePerMillion: $model->input_rate,
            outputRatePerMillion: $model->output_rate,
            creditValue: CreditValuation::current($user),
        );

        $period = $this->period($user);

        $usage = $this->drawCredits->handle($user, [
            'credits_used' => $cost['credits_used'],
            'usage' => [
                'subscription_id' => $user->subscription('default')?->id,
                'ai_model_id' => $model->id,
                'provider' => $model->provider,
                'model' => $model->model,
                'feature' => $feature->value,
                'input_tokens' => $response->usage->inputTokens,
                'output_tokens' => $response->usage->outputTokens,
                'ai_charge' => $cost['ai_charge'],
                'platform_charge' => $cost['platform_charge'],
                'total_charge' => $cost['total_charge'],
                'period_start' => $period[0],
                'period_end' => $period[1],
            ],
        ]);

        return ['credits_used' => $cost['credits_used'], 'usage_id' => $usage->id];
    }

    /**
     * The billing period the call belongs to, taken from the live allowance
     * grant that outlives the others: it was funded for exactly that window.
     * With no allowance granted yet, the current month stands in.
     *
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}
     */
    private function period(User $user): array
    {
        $grant = CreditGrant::query()
            ->ownedBy($user->getKey())
            ->spendable()
            ->where(fn ($query) => $query
                ->where('type', CreditGrantType::Trial)
                ->orWhere('type', CreditGrantType::Plan))
            ->orderByDesc('expires_at')
            ->orderByDesc('id')
            ->first();

        if ($grant instanceof CreditGrant) {
            return [
                CarbonImmutable::instance($grant->created_at),
                CarbonImmutable::instance($grant->expires_at),
            ];
        }

        return [CarbonImmutable::now()->startOfMonth(), CarbonImmutable::now()->endOfMonth()];
    }
}
