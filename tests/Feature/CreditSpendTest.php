<?php

declare(strict_types=1);

use App\Actions\Billing\DrawCredits;
use App\Ai\Agents\MeteredAgent;
use App\Enums\AiFeature;
use App\Exceptions\AiAccessExpiredException;
use App\Exceptions\AiCreditsExhaustedException;
use App\Models\AiModel;
use App\Models\CreditGrant;
use App\Models\FeatureAiSetting;
use App\Models\Usage;
use App\Models\User;
use App\Queries\CreditBalance;
use App\Support\AiCallResult;
use App\Support\AiGateway;
use Illuminate\Support\Carbon;
use Laravel\Ai\Responses\Data\Meta;
use Laravel\Ai\Responses\Data\TextUsage;
use Laravel\Ai\Responses\TextResponse;

afterEach(function (): void {
    Carbon::setTestNow();
});

/**
 * 1,000 input tokens at $0.25/M plus 500 output at $2/M: ai $0.00125,
 * platform $0.00075, total $0.002 — 0.2 credits at the $0.01 value.
 */
function fixedAnswer(int $inputTokens = 1_000, int $outputTokens = 500): TextResponse
{
    return new TextResponse(
        'Order the soup first.',
        new TextUsage($inputTokens, $outputTokens),
        new Meta('openai', 'gpt-5-mini'),
    );
}

function gateway(): AiGateway
{
    return app(AiGateway::class);
}

beforeEach(function (): void {
    $model = AiModel::factory()->create();

    // Phase 3: the gateway resolves provider, model and the token bound from
    // the per-feature settings, so every feature the tests call is configured.
    foreach (AiFeature::cases() as $feature) {
        FeatureAiSetting::factory()->feature($feature)->forModel($model)->create();
    }
});

it('answers, records one usage row and draws the exact credits', function (): void {
    $user = User::factory()->premium()->create();
    $grant = CreditGrant::factory()->for($user)->trial()->create();

    MeteredAgent::fake([fixedAnswer()]);

    $result = gateway()->generate(
        $user,
        AiFeature::RolePlayQuestion,
        'Ask one spoken-English question.',
        'Topic: ordering food',
    );

    expect($result->text)->toBe('Order the soup first.')
        ->and($result->creditsUsed)->toBe('0.200000')
        ->and($result->inputTokens)->toBe(1_000)
        ->and($result->outputTokens)->toBe(500);

    $usage = Usage::query()->sole();
    $creditGrant = $grant->refresh();

    expect($usage->user_id)->toBe($user->id)
        ->and($usage->feature)->toBe(AiFeature::RolePlayQuestion)
        ->and($usage->provider)->toBe('openai')
        ->and($usage->model)->toBe('gpt-5-mini')
        ->and($usage->ai_model_id)->toBe(AiModel::query()->sole()->id)
        ->and($usage->ai_charge)->toBe('0.00125000')
        ->and($usage->platform_charge)->toBe('0.00075000')
        ->and($usage->total_charge)->toBe('0.00200000')
        ->and($usage->credits_used)->toBe('0.20000000')
        ->and($creditGrant->credits_remaining)->toBe('249.80000000');
});

it('bounds every call with max tokens', function (): void {
    $user = User::factory()->premium()->create();
    CreditGrant::factory()->for($user)->trial()->create();

    MeteredAgent::fake([fixedAnswer()]);

    gateway()->generate(
        $user,
        AiFeature::TopicSuggestion,
        'Suggest topics.',
        'Hobbies please',
        maxTokens: 512,
    );

    MeteredAgent::assertPrompted(
        fn (object $prompt): bool => $prompt->agent->maxTokens() === 512
            && $prompt->prompt === 'Hobbies please',
    );
});

it('draws plan and trial credits before bought top-ups, earliest expiry first', function (): void {
    $user = User::factory()->premium()->create();

    $planLate = CreditGrant::factory()->for($user)->create([
        'expires_at' => now()->addDays(20),
    ]);
    $planSoon = CreditGrant::factory()->for($user)->remaining('0.1')
        ->create(['expires_at' => now()->addDays(5)]);
    $topup = CreditGrant::factory()->for($user)->topup()
        ->create(['expires_at' => now()->addDays(1)]);

    MeteredAgent::fake([fixedAnswer()]);

    gateway()->generate($user, AiFeature::RolePlayQuestion, 'Ask.', 'Answer.');

    // 0.2 credits: the 0.1 nearest-expiry plan grant first, then the other
    // plan grant — the earlier-expiring top-up waits its turn.
    expect($planSoon->refresh()->credits_remaining)->toBe('0.00000000')
        ->and($planLate->refresh()->credits_remaining)->toBe('499.90000000')
        ->and($topup->refresh()->credits_remaining)->toBe('75.00000000');
});

it('excludes expired grants from the balance and refuses AI at zero', function (): void {
    $user = User::factory()->premium()->create();
    CreditGrant::factory()->for($user)->expired()->create();

    MeteredAgent::fake([fixedAnswer()]);

    expect(app(CreditBalance::class)->displayed($user))->toBe('0.000000');

    $before = CreditGrant::query()->get()->modelKeys();

    expect(fn (): AiCallResult => gateway()->generate(
        $user,
        AiFeature::RolePlayQuestion,
        'Ask.',
        'Answer.',
    ))->toThrow(AiCreditsExhaustedException::class);

    expect(CreditGrant::query()->get()->modelKeys())->toBe($before)
        ->and(Usage::query()->count())->toBe(0);
});

it('records the true cost of an overshooting call and clamps the shown balance at zero', function (): void {
    $user = User::factory()->premium()->create();
    $grant = CreditGrant::factory()->for($user)->remaining('0.1')->create();

    MeteredAgent::fake([fixedAnswer(), fixedAnswer()]);

    // The call started with 0.1 credits and cost 0.2: it finishes, the true
    // cost is recorded, and the last-drawn grant carries the 0.1 debt.
    $result = gateway()->generate($user, AiFeature::RolePlayQuestion, 'Ask.', 'One.');

    expect($result->creditsUsed)->toBe('0.200000')
        ->and($grant->refresh()->credits_remaining)->toBe('-0.10000000')
        ->and(Usage::query()->count())->toBe(1)
        ->and(Usage::query()->sole()->credits_used)->toBe('0.20000000')
        ->and(app(CreditBalance::class)->outstanding($user))->toBe('-0.10000000')
        ->and(app(CreditBalance::class)->displayed($user))->toBe('0.000000');

    // Only AI locks at zero: the next call is refused without touching the
    // provider or the ledger.
    expect(fn (): AiCallResult => gateway()->generate(
        $user,
        AiFeature::RolePlayQuestion,
        'Ask.',
        'Two.',
    ))->toThrow(AiCreditsExhaustedException::class);

    MeteredAgent::assertPromptedTimes(1);
});

it('never charges a call whose provider request failed', function (): void {
    $user = User::factory()->premium()->create();
    $grant = CreditGrant::factory()->for($user)->trial()->create();

    MeteredAgent::fake([
        function (): TextResponse {
            throw new RuntimeException('Provider unreachable');
        },
    ]);

    expect(fn (): AiCallResult => gateway()->generate(
        $user,
        AiFeature::RolePlayQuestion,
        'Ask.',
        'Answer.',
    ))->toThrow(RuntimeException::class);

    expect(Usage::query()->count())->toBe(0)
        ->and($grant->refresh()->credits_remaining)->toBe('250.00000000');
});

it('refuses AI for a learner without premium access, credits untouched', function (): void {
    $user = User::factory()->create();

    MeteredAgent::fake([fixedAnswer()]);

    expect(fn (): AiCallResult => gateway()->generate(
        $user,
        AiFeature::RolePlayQuestion,
        'Ask.',
        'Answer.',
    ))->toThrow(AiAccessExpiredException::class);

    MeteredAgent::assertNeverPrompted();
});

it('refuses to run when no priced model is configured', function (): void {
    $user = User::factory()->premium()->create();
    CreditGrant::factory()->for($user)->trial()->create();

    AiModel::query()->delete();

    expect(fn (): AiCallResult => gateway()->generate(
        $user,
        AiFeature::RolePlayQuestion,
        'Ask.',
        'Answer.',
    ))->toThrow(RuntimeException::class);
});

it('charges by the model rate history row in force', function (): void {
    $user = User::factory()->premium()->create();
    CreditGrant::factory()->for($user)->trial()->create();

    AiModel::query()->delete();
    AiModel::factory()->create(['input_rate' => '1.25', 'output_rate' => '10']);

    MeteredAgent::fake([fixedAnswer(100_000, 100_000)]);

    $result = gateway()->generate($user, AiFeature::RolePlayQuestion, 'Ask.', 'Answer.');

    // ai = 100k*1.25/M + 100k*10/M = 0.125 + 1.000 = 1.125; total = 1.80.
    expect($result->creditsUsed)->toBe('180.000000');
});

it('keeps the ledger exact when two overlapping calls split the last credits', function (): void {
    $user = User::factory()->premium()->create();

    $first = CreditGrant::factory()->for($user)->remaining('0.1')
        ->create(['expires_at' => now()->addDays(2)]);
    $second = CreditGrant::factory()->for($user)->remaining('0.1')
        ->create(['expires_at' => now()->addDays(5)]);

    $draw = app(DrawCredits::class);

    // Two calls that started while both grants still held credits — the race
    // the row lock serialises. Each must be metered in full, and one credit
    // may never be handed to two calls: the first empties the earliest-expiry
    // grant and takes its remainder from the next, and the second does the
    // same against what is genuinely left.
    $draw->handle($user, drawCall('0.150000'));
    $draw->handle($user, drawCall('0.150000'));

    expect($first->refresh()->credits_remaining)->toBe('0.00000000')
        ->and($second->refresh()->credits_remaining)->toBe('-0.10000000')
        ->and(Usage::query()->count())->toBe(2)
        ->and(Usage::query()->pluck('credits_used')->all())
        ->toBe(['0.15000000', '0.15000000'])
        ->and(app(CreditBalance::class)->displayed($user))->toBe('0.000000')
        ->and(app(CreditBalance::class)->outstanding($user))->toBe('-0.10000000');
});

/**
 * One finished call's draw request, shaped the way AiGateway sends it.
 *
 * @return array{usage: array<string, mixed>, credits_used: string}
 */
function drawCall(string $credits): array
{
    return [
        'credits_used' => $credits,
        'usage' => [
            'subscription_id' => null,
            'ai_model_id' => null,
            'provider' => 'openai',
            'model' => 'gpt-5-mini',
            'feature' => AiFeature::RolePlayQuestion->value,
            'input_tokens' => 1_000,
            'output_tokens' => 500,
            'ai_charge' => '0.00125000',
            'platform_charge' => '0.00075000',
            'total_charge' => '0.00200000',
            'period_start' => now(),
            'period_end' => now()->addMonth(),
        ],
    ];
}
