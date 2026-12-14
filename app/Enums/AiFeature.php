<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * The AI features a metered call can belong to.
 *
 * Every usage row names one of these so credit history and margin reports can
 * attribute a call, and so Phase 3 can pick a model per feature.
 */
enum AiFeature: string
{
    case TopicSuggestion = 'topic_suggestion';

    case RolePlayQuestion = 'role_play_question';

    case FeedbackAutofill = 'feedback_autofill';

    /** The words the learner sees in credit history. */
    public function label(): string
    {
        return match ($this) {
            self::TopicSuggestion => 'Topic suggestion',
            self::RolePlayQuestion => 'Role-play question',
            self::FeedbackAutofill => 'Answer feedback',
        };
    }

    /**
     * Whether an admin can set how many items this feature asks the provider for.
     *
     * Only topic suggestion counts items today, and its count is the size of a
     * paid call, so it belongs to the admin settings rather than the learner's
     * request.
     */
    public function usesTopicCount(): bool
    {
        return $this === self::TopicSuggestion;
    }
}
