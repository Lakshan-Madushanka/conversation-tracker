<?php

declare(strict_types=1);

use App\Ai\Agents\MeteredStructuredAgent;
use App\Enums\AiFeature;
use App\Models\AiModel;
use App\Models\CreditGrant;
use App\Models\FeatureAiSetting;
use App\Models\PracticeFeedbackEntry;
use App\Models\PracticeQuestion;
use App\Models\Usage;
use App\Models\User;
use App\Queries\FeatureAiSettings;
use Laravel\Ai\Responses\Data\Meta;
use Laravel\Ai\Responses\Data\TextUsage;
use Laravel\Ai\Responses\StructuredTextResponse;

/**
 * One structured answer with a real token count: 1,000 in at $0.25/M plus 500
 * out at $2/M is $0.002, which is 0.2 credits at the $0.01 credit value.
 *
 * @param  array<string, mixed>  $data
 */
function structuredAnswer(array $data, int $inputTokens = 1_000, int $outputTokens = 500): StructuredTextResponse
{
    return new StructuredTextResponse(
        $data,
        (string) json_encode($data),
        new TextUsage($inputTokens, $outputTokens),
        new Meta('openai', 'gpt-5-mini'),
    );
}

beforeEach(function (): void {
    $model = AiModel::factory()->create();

    foreach (AiFeature::cases() as $feature) {
        FeatureAiSetting::factory()->feature($feature)->forModel($model)->create();
    }
});

it('suggests topics from the description and records one metered call', function (): void {
    $user = User::factory()->premium()->create();
    $grant = CreditGrant::factory()->for($user)->trial()->create();

    MeteredStructuredAgent::fake([
        structuredAnswer(['topics' => [
            'Ordering coffee and making small talk',
            'Asking a neighbour for directions',
            'A first day at a new job',
        ]]),
    ]);

    $this->actingAs($user)
        ->postJson(route('ai.topics'), ['description' => 'I want to sound less formal at work'])
        ->assertOk()
        ->assertJsonCount(3, 'topics')
        ->assertJson([
            'credits_used' => '0.200000',
            'balance' => '249.80000000',
        ]);

    MeteredStructuredAgent::assertPrompted(
        fn (object $prompt): bool => str_contains($prompt->prompt, 'less formal at work'),
    );

    $usage = Usage::query()->sole();

    expect($usage->feature)->toBe(AiFeature::TopicSuggestion)
        ->and($usage->credits_used)->toBe('0.20000000')
        ->and($grant->refresh()->credits_remaining)->toBe('249.80000000');
});

it('asks for the number of topics the admin set, not the number the learner sent', function (): void {
    $user = User::factory()->premium()->create();
    CreditGrant::factory()->for($user)->trial()->create();

    FeatureAiSetting::query()
        ->where('feature', AiFeature::TopicSuggestion->value)
        ->update(['options' => ['topic_count' => 2]]);
    app(FeatureAiSettings::class)->invalidate();

    MeteredStructuredAgent::fake([structuredAnswer(['topics' => ['At the market', 'At the doctor']])]);

    $this->actingAs($user)
        ->postJson(route('ai.topics'), ['topic_count' => 50, 'count' => 50])
        ->assertOk()
        ->assertJsonCount(2, 'topics');

    MeteredStructuredAgent::assertPrompted(
        fn (object $prompt): bool => str_contains($prompt->prompt, 'Suggest 2 role-play practice topics'),
    );
});

it('offers a general topic when the learner leaves the description empty', function (): void {
    $user = User::factory()->premium()->create();
    CreditGrant::factory()->for($user)->trial()->create();

    MeteredStructuredAgent::fake([structuredAnswer(['topics' => ['Planning a weekend trip']])]);

    $this->actingAs($user)
        ->postJson(route('ai.topics'), ['description' => '   '])
        ->assertOk()
        ->assertJson(['topics' => ['Planning a weekend trip']]);

    MeteredStructuredAgent::assertPrompted(
        fn (object $prompt): bool => str_contains($prompt->prompt, 'everyday spoken English')
            && ! str_contains($prompt->prompt, 'The learner wrote this'),
    );
});

it('refuses a topic suggestion without premium access and never asks the provider', function (): void {
    $user = User::factory()->create();
    CreditGrant::factory()->for($user)->trial()->create();

    MeteredStructuredAgent::fake([structuredAnswer(['topics' => ['Anything']])]);

    $this->actingAs($user)
        ->postJson(route('ai.topics'))
        ->assertForbidden()
        ->assertJson(['reason' => 'premium_required']);

    MeteredStructuredAgent::assertNeverPrompted();

    expect(Usage::query()->count())->toBe(0)
        ->and(CreditGrant::query()->count())->toBe(1);
});

it('refuses an expired trial the same way, however the credits look', function (): void {
    $user = User::factory()->create([
        'trial_ends_at' => now()->subDay(),
        'trial_used_at' => now()->subWeek(),
    ]);
    CreditGrant::factory()->for($user)->trial()->create();

    MeteredStructuredAgent::fake([structuredAnswer(['topics' => ['Anything']])]);

    $this->actingAs($user)
        ->postJson(route('ai.topics'))
        ->assertForbidden()
        ->assertJson(['reason' => 'premium_required', 'plans_url' => route('plans.index')]);

    MeteredStructuredAgent::assertNeverPrompted();

    expect(Usage::query()->count())->toBe(0);
});

it('refuses with a top-up path when the credits are gone', function (): void {
    $user = User::factory()->premium()->create();
    CreditGrant::factory()->for($user)->expired()->create();

    MeteredStructuredAgent::fake([structuredAnswer(['topics' => ['Anything']])]);

    $this->actingAs($user)
        ->postJson(route('ai.autofill'), [
            'topic' => 'Travel',
            'question' => 'Where did you go?',
            'answer' => 'I go to beach last summer.',
        ])
        ->assertStatus(402)
        ->assertJson(['reason' => 'credits_exhausted', 'plans_url' => route('plans.index')]);

    MeteredStructuredAgent::assertNeverPrompted();

    expect(Usage::query()->count())->toBe(0);
});

it('refuses an unpriced model instead of running an unbilled call', function (): void {
    $user = User::factory()->premium()->create();
    CreditGrant::factory()->for($user)->trial()->create();

    AiModel::query()->delete();
    FeatureAiSetting::query()->update(['model' => 'an-unpriced-model']);
    app(FeatureAiSettings::class)->invalidate();

    MeteredStructuredAgent::fake([structuredAnswer(['topics' => ['Anything']])]);

    $this->actingAs($user)
        ->postJson(route('ai.topics'))
        ->assertServiceUnavailable()
        ->assertJson(['reason' => 'unavailable']);

    MeteredStructuredAgent::assertNeverPrompted();

    expect(Usage::query()->count())->toBe(0)
        ->and(CreditGrant::query()->sole()->credits_remaining)->toBe('250.00000000');
});

it('tells the learner to try again when the topics come back unusable, and keeps the charge', function (): void {
    $user = User::factory()->premium()->create();
    $grant = CreditGrant::factory()->for($user)->trial()->create();

    MeteredStructuredAgent::fake([structuredAnswer(['topics' => ['', '   ', 7]])]);

    $this->actingAs($user)
        ->postJson(route('ai.topics'))
        ->assertServiceUnavailable()
        ->assertJson(['reason' => 'unusable_answer']);

    // The tokens were spent, so the call is recorded even though nothing usable
    // arrived. Only the unusable half is refused.
    expect(Usage::query()->count())->toBe(1)
        ->and($grant->refresh()->credits_remaining)->toBe('249.80000000');
});

it('cuts a topic that will not fit the field it fills', function (): void {
    $user = User::factory()->premium()->create();
    CreditGrant::factory()->for($user)->trial()->create();

    $runon = 'Planning a weekend trip with the new colleagues from work and deciding which small town on the coast to visit together and what to pack for the weather';

    MeteredStructuredAgent::fake([structuredAnswer(['topics' => [$runon]])]);

    $topic = $this->actingAs($user)
        ->postJson(route('ai.topics'))
        ->assertOk()
        ->assertJsonCount(1, 'topics')
        ->json('topics.0');

    expect($topic)->toBeString()
        ->and($topic)->not->toBe($runon)
        ->and(mb_strlen((string) $topic))->toBeLessThanOrEqual(120)
        ->and(str_ends_with((string) $topic, 'and'))->toBeFalse();
});

it('asks the next role-play question without repeating the ones already asked', function (): void {
    $user = User::factory()->premium()->create();
    CreditGrant::factory()->for($user)->trial()->create();

    MeteredStructuredAgent::fake([structuredAnswer([
        'role' => 'a hotel receptionist',
        'question' => 'Do you have a reservation under that name?',
    ])]);

    $this->actingAs($user)
        ->postJson(route('ai.rolePlay'), [
            'topic' => 'Checking into a hotel',
            'asked' => ['Good evening, what can I do for you?', 'How many nights are you staying?'],
        ])
        ->assertOk()
        ->assertJson([
            'role' => 'a hotel receptionist',
            'question' => 'Do you have a reservation under that name?',
            'credits_used' => '0.200000',
        ]);

    MeteredStructuredAgent::assertPrompted(
        fn (object $prompt): bool => str_contains($prompt->prompt, 'Checking into a hotel')
            && str_contains($prompt->prompt, 'How many nights are you staying?')
            && str_contains($prompt->prompt, 'must not be repeated'),
    );

    expect(Usage::query()->sole()->feature)->toBe(AiFeature::RolePlayQuestion)
        ->and(PracticeQuestion::query()->count())->toBe(0);
});

it('opens the first role-play turn when nothing has been asked yet', function (): void {
    $user = User::factory()->premium()->create();
    CreditGrant::factory()->for($user)->trial()->create();

    MeteredStructuredAgent::fake([structuredAnswer([
        'role' => 'a barista',
        'question' => 'What can I get started for you?',
    ])]);

    $this->actingAs($user)
        ->postJson(route('ai.rolePlay'), ['topic' => 'Ordering coffee'])
        ->assertOk()
        ->assertJson(['question' => 'What can I get started for you?']);

    MeteredStructuredAgent::assertPrompted(
        fn (object $prompt): bool => str_contains($prompt->prompt, 'No turns have been exchanged yet'),
    );
});

it('refuses a role-play question with no topic, the same rule the button follows', function (): void {
    $user = User::factory()->premium()->create();
    CreditGrant::factory()->for($user)->trial()->create();

    MeteredStructuredAgent::fake([structuredAnswer(['question' => 'Anything?'])]);

    $this->actingAs($user)
        ->postJson(route('ai.rolePlay'))
        ->assertStatus(422)
        ->assertJsonValidationErrors(['topic']);

    MeteredStructuredAgent::assertNeverPrompted();
});

it('fills the overall remark and five feedback boxes from the question and the spoken answer', function (): void {
    $user = User::factory()->premium()->create();
    $grant = CreditGrant::factory()->for($user)->trial()->create();

    MeteredStructuredAgent::fake([structuredAnswer([
        'overall_feedback' => 'You got your idea across clearly. Watch the past tense next time.',
        'mistakes' => [[
            'original' => 'I go to beach last summer.',
            'correction' => 'I went to the beach last summer.',
            'reason' => 'Past time needs the past form of the verb.',
        ]],
        'vocabulary' => [[
            'word' => 'seaside',
            'meaning' => 'the area by the sea where people go to relax',
            'example' => 'We spent the day at the seaside.',
        ]],
        'phrases' => [[
            'phrase' => 'I felt right at home',
            'meaning' => 'you were comfortable with the people there',
            'example' => 'The staff were so warm that I felt right at home.',
        ]],
        'grammar_notes' => [[
            'text' => 'Use "the" before a specific place you both know about.',
            'key' => 'the',
            'examples' => [
                'I went to the beach.',
                'The cafe is near here.',
                'Please close the door.',
            ],
        ]],
        'natural_version' => 'I headed to the beach last summer and it was exactly what I needed.',
    ])]);

    $this->actingAs($user)
        ->postJson(route('ai.autofill'), [
            'topic' => 'Holidays',
            'question' => 'Where did you go last summer?',
            'answer' => 'I go to beach last summer.',
            'turns' => [['question' => 'Do you like travelling?', 'answer' => 'Yes, I love it.']],
        ])
        ->assertOk()
        ->assertJson([
            'overall_feedback' => 'You got your idea across clearly. Watch the past tense next time.',
            'mistakes' => [['original' => 'I go to beach last summer.']],
            'vocabulary' => [['word' => 'seaside']],
            'phrases' => [['phrase' => 'I felt right at home']],
            'grammar_notes' => [[
                'html' => '<p>Use &quot;<strong>the</strong>&quot; before a specific place you both know about.</p>'
                    .'<p>Examples:</p><ul>'
                    .'<li>I went to the beach.</li>'
                    .'<li>The cafe is near here.</li>'
                    .'<li>Please close the door.</li>'
                    .'</ul>',
                'needs_bold' => false,
            ]],
            'natural_version' => 'I headed to the beach last summer and it was exactly what I needed.',
            'credits_used' => '0.200000',
        ]);

    MeteredStructuredAgent::assertPrompted(
        fn (object $prompt): bool => str_contains($prompt->prompt, 'Do you like travelling?')
            && str_contains($prompt->prompt, 'I go to beach last summer.')
            && str_contains((string) $prompt->agent->instructions(), '1 to 4 exact words'),
    );

    // The answer is only computed. Storing it stays the editor's normal save path,
    // so no question row appears from an autofill call.
    expect(PracticeQuestion::query()->count())->toBe(0)
        ->and(PracticeFeedbackEntry::query()->count())->toBe(0)
        ->and(Usage::query()->sole()->feature)->toBe(AiFeature::FeedbackAutofill)
        ->and($grant->refresh()->credits_remaining)->toBe('249.80000000');
});

it('returns a grammar note plain and flagged when its key cannot make a review blank', function (): void {
    $user = User::factory()->premium()->create();
    CreditGrant::factory()->for($user)->trial()->create();

    MeteredStructuredAgent::fake([structuredAnswer([
        'overall_feedback' => 'Clear answer.',
        'mistakes' => [],
        'vocabulary' => [],
        'phrases' => [],
        'grammar_notes' => [[
            'text' => 'Use the past simple for finished actions.',
            'key' => 'past simple for finished actions',
            'examples' => ['I went to the park yesterday.', 'She finished her homework last night.'],
        ]],
        'natural_version' => '',
    ])]);

    $this->actingAs($user)
        ->postJson(route('ai.autofill'), [
            'topic' => 'Holidays',
            'question' => 'Where did you go?',
            'answer' => 'I go to the beach.',
        ])
        ->assertOk()
        ->assertJsonPath('grammar_notes.0.html', '<p>Use the past simple for finished actions.</p>'
            .'<p>Examples:</p><ul>'
            .'<li>I went to the park yesterday.</li>'
            .'<li>She finished her homework last night.</li>'
            .'</ul>')
        ->assertJsonPath('grammar_notes.0.needs_bold', true);
});

it('drops the invented rows a provider adds to an empty answer', function (): void {
    $user = User::factory()->premium()->create();
    CreditGrant::factory()->for($user)->trial()->create();

    MeteredStructuredAgent::fake([structuredAnswer([
        'mistakes' => [
            ['original' => 'I go to beach.', 'correction' => 'I went to the beach.'],
            ['original' => '', 'correction' => '', 'reason' => ''],
            ['correction' => 'A correction with nothing to fix.'],
        ],
        'vocabulary' => [],
        'phrases' => [],
        'grammar_notes' => [],
        'natural_version' => '',
    ])]);

    $this->actingAs($user)
        ->postJson(route('ai.autofill'), [
            'topic' => 'Holidays',
            'question' => 'Where did you go?',
            'answer' => 'I go to beach.',
        ])
        ->assertOk()
        ->assertJsonCount(1, 'mistakes')
        ->assertJson(['natural_version' => '', 'overall_feedback' => ''])
        ->assertJsonPath('vocabulary', [])
        ->assertJsonPath('phrases', [])
        ->assertJsonPath('grammar_notes', []);
});

it('keeps an overall remark when the model filled no boxes', function (): void {
    $user = User::factory()->premium()->create();
    CreditGrant::factory()->for($user)->trial()->create();

    MeteredStructuredAgent::fake([structuredAnswer([
        'overall_feedback' => '  Clear, friendly answer.  ',
        'mistakes' => [],
        'vocabulary' => [],
        'phrases' => [],
        'grammar_notes' => [],
        'natural_version' => '',
    ])]);

    $this->actingAs($user)
        ->postJson(route('ai.autofill'), [
            'topic' => 'Holidays',
            'question' => 'Where did you go?',
            'answer' => 'I went to the beach.',
        ])
        ->assertOk()
        ->assertJson([
            'overall_feedback' => 'Clear, friendly answer.',
            'natural_version' => '',
        ]);
});

it('refuses feedback when there is no answer to mark', function (): void {
    $user = User::factory()->premium()->create();
    CreditGrant::factory()->for($user)->trial()->create();

    MeteredStructuredAgent::fake([structuredAnswer(['natural_version' => 'Anything'])]);

    $this->actingAs($user)
        ->postJson(route('ai.autofill'), ['topic' => 'Holidays', 'question' => 'Where did you go?'])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['answer']);

    MeteredStructuredAgent::assertNeverPrompted();
});

it('accepts only text, so no request in AI Mode can carry audio', function (): void {
    $user = User::factory()->premium()->create();
    CreditGrant::factory()->for($user)->trial()->create();

    MeteredStructuredAgent::fake([structuredAnswer(['natural_version' => 'Anything'])]);

    $this->actingAs($user)
        ->postJson(route('ai.autofill'), [
            'topic' => 'Holidays',
            'question' => 'Where did you go?',
            'answer' => ['a.wav'],
        ])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['answer']);

    MeteredStructuredAgent::assertNeverPrompted();
});
