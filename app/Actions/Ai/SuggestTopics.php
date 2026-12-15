<?php

declare(strict_types=1);

namespace App\Actions\Ai;

use App\Enums\AiFeature;
use App\Exceptions\AiAnswerUnusableException;
use App\Models\FeatureAiSetting;
use App\Models\User;
use App\Queries\FeatureAiSettings;
use App\Support\AiAnswers;
use App\Support\AiGateway;
use Illuminate\Contracts\JsonSchema\JsonSchema;

/**
 * The topic suggestions behind the "Ask AI" popup.
 *
 * The learner may describe what they want to practise or leave the box empty and
 * take whatever fits a general session. The count comes from the feature's
 * admin settings rather than the request, because it sets the size of a paid
 * call; the popup only ever receives that many topics, each short enough to
 * belong in the topic field it fills.
 */
final readonly class SuggestTopics
{
    /** A topic names a session in the library, so it stays within the field's own bound. */
    private const int MAX_TOPIC_LENGTH = 120;

    /** The description is a hint, not a transcript; keeping it short keeps the call cheap. */
    private const int MAX_DESCRIPTION_LENGTH = 600;

    private const string INSTRUCTIONS = <<<'TEXT'
        You help an adult English learner choose a topic for a spoken role-play practice session.

        Return concrete situations the learner can talk about out loud with one other person, such as
        "Ordering coffee and making small talk with the barista". Avoid abstract subject areas, exam
        names, grammar points and anything that cannot be spoken about in a few minutes.

        Write each topic as a short plain phrase a learner would type into a topic field: no numbering,
        no quotes, no trailing punctuation, no explanation. Keep every topic clearly different from the
        others so the list reads as a real choice.
        TEXT;

    public function __construct(
        private AiGateway $gateway,
        private FeatureAiSettings $featureSettings,
    ) {}

    /**
     * @return array{topics: non-empty-list<string>, credits_used: string}
     */
    public function handle(User $user, ?string $description = null): array
    {
        $count = $this->topicCount();
        $description = trim((string) $description);

        $result = $this->gateway->generateStructured(
            user: $user,
            feature: AiFeature::TopicSuggestion,
            instructions: self::INSTRUCTIONS,
            prompt: $description === ''
                ? "Suggest {$count} role-play practice topics for a learner working on everyday spoken English."
                : "The learner wrote this about what they want to practise:\n\n"
                    .mb_substr($description, 0, self::MAX_DESCRIPTION_LENGTH)
                    ."\n\nSuggest {$count} role-play practice topics that fit what they asked for.",
            schema: fn (JsonSchema $schema): array => [
                'topics' => $schema
                    ->array()
                    ->items($schema->string()->max(self::MAX_TOPIC_LENGTH))
                    ->min(1)
                    ->max($count)
                    ->unique()
                    ->required()
                    ->description("Exactly {$count} distinct role-play topics."),
            ],
        );

        $topics = AiAnswers::texts($result->data['topics'] ?? null, $count, self::MAX_TOPIC_LENGTH);

        if ($topics === []) {
            throw new AiAnswerUnusableException;
        }

        return [
            'topics' => $topics,
            'credits_used' => $result->creditsUsed,
        ];
    }

    /**
     * How many topics this installation asks for.
     *
     * Read from the cached settings the gateway will charge from, so the schema
     * bound and the billed call always agree.
     */
    private function topicCount(): int
    {
        $setting = $this->featureSettings->for(AiFeature::TopicSuggestion);

        return $setting instanceof FeatureAiSetting
            ? $setting->topicCount()
            : FeatureAiSetting::DEFAULT_TOPIC_COUNT;
    }
}
