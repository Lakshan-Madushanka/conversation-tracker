<?php

declare(strict_types=1);

namespace App\Actions\Ai;

use App\Enums\AiFeature;
use App\Exceptions\AiAnswerUnusableException;
use App\Models\User;
use App\Support\AiAnswers;
use App\Support\AiGateway;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;

/**
 * The feedback the AI writes for one question of a role-play.
 *
 * The learner's spoken or typed answer goes up as text only — the audio never
 * leaves the browser — and the answer comes back as the overall remark and the
 * five boxes the editor already shows. Nothing is stored here: the client places
 * the words in the form and the normal save path writes them, then the fields are
 * locked. A call that returns nothing usable is refused rather than half-filled,
 * so a learner never has to work out which boxes the AI forgot.
 */
final readonly class AutofillQuestionFeedback
{
    /** What each box may hold, so one long answer cannot fill the editor with noise. */
    private const int MAX_MISTAKES = 6;

    private const int MAX_WORDS = 8;

    private const int MAX_PHRASES = 6;

    private const int MAX_GRAMMAR_NOTES = 4;

    private const int MAX_SENTENCE_LENGTH = 300;

    private const int MAX_NATURAL_LENGTH = 2000;

    private const int MAX_OVERALL_LENGTH = 1000;

    private const string INSTRUCTIONS = <<<'TEXT'
        You are an English tutor marking one turn of a spoken role-play a learner has just answered. You
        are given the topic, the question asked, and what the learner said.
        TEXT;

    public function __construct(private AiGateway $gateway) {}

    /**
     * The overall remark and the five boxes, each row holding the fields named
     * in `schema()`.
     *
     * @param  list<array{question: string, answer: string}>  $priorTurns
     * @return array{
     *     overall_feedback: string,
     *     mistakes: list<array<string, string>>,
     *     vocabulary: list<array<string, string>>,
     *     phrases: list<array<string, string>>,
     *     grammar_notes: list<string>,
     *     natural_version: string,
     *     credits_used: string
     * }
     */
    public function handle(
        User $user,
        string $topic,
        string $question,
        string $answer,
        array $priorTurns = [],
    ): array {
        $result = $this->gateway->generateStructured(
            user: $user,
            feature: AiFeature::FeedbackAutofill,
            instructions: self::INSTRUCTIONS."\n".$this->boxRules(),
            prompt: $this->prompt($topic, $question, $answer, $priorTurns),
            schema: fn (JsonSchema $schema): array => $this->schema($schema),
        );

        $data = $result->data;

        $autofill = [
            'overall_feedback' => AiAnswers::text($data['overall_feedback'] ?? null, self::MAX_OVERALL_LENGTH),
            'mistakes' => AiAnswers::rows(
                $data['mistakes'] ?? null,
                required: ['original', 'correction'],
                maxLengths: [
                    'original' => self::MAX_SENTENCE_LENGTH,
                    'correction' => self::MAX_SENTENCE_LENGTH,
                    'reason' => self::MAX_SENTENCE_LENGTH,
                ],
                max: self::MAX_MISTAKES,
            ),
            'vocabulary' => AiAnswers::rows(
                $data['vocabulary'] ?? null,
                required: ['word', 'meaning'],
                maxLengths: [
                    'word' => 80,
                    'meaning' => self::MAX_SENTENCE_LENGTH,
                    'example' => self::MAX_SENTENCE_LENGTH,
                ],
                max: self::MAX_WORDS,
            ),
            'phrases' => AiAnswers::rows(
                $data['phrases'] ?? null,
                required: ['phrase', 'meaning'],
                maxLengths: [
                    'phrase' => self::MAX_SENTENCE_LENGTH,
                    'meaning' => self::MAX_SENTENCE_LENGTH,
                    'example' => self::MAX_SENTENCE_LENGTH,
                ],
                max: self::MAX_PHRASES,
            ),
            'grammar_notes' => AiAnswers::texts($data['grammar_notes'] ?? null, self::MAX_GRAMMAR_NOTES),
            'natural_version' => AiAnswers::text($data['natural_version'] ?? null, self::MAX_NATURAL_LENGTH),
            'credits_used' => $result->creditsUsed,
        ];

        if ($this->isBlank($autofill)) {
            throw new AiAnswerUnusableException;
        }

        return $autofill;
    }

    /**
     * The shape each box is asked for, written as the editor reads it.
     *
     * @return array<string, Type>
     */
    private function schema(JsonSchema $schema): array
    {
        $sentence = fn (): Type => $schema->string()->max(self::MAX_SENTENCE_LENGTH);

        return [
            'overall_feedback' => $schema->string()
                ->max(self::MAX_OVERALL_LENGTH)
                ->required()
                ->description('A short overall remark about the answer as a whole: what went well and the main thing to improve.'),
            'mistakes' => $schema->array()
                ->items($schema->object([
                    'original' => $sentence()->required()->description('The learner wording that needs fixing, quoted.'),
                    'correction' => $sentence()->required()->description('How to say it correctly.'),
                    'reason' => $sentence()->required()->description('Why, in plain words a learner acts on.'),
                ]))
                ->min(0)->max(self::MAX_MISTAKES),
            'vocabulary' => $schema->array()
                ->items($schema->object([
                    'word' => $schema->string()->max(80)->required()->description('One useful word from the answer or the topic.'),
                    'meaning' => $sentence()->required()->description('What it means in this context.'),
                    'example' => $sentence()->required()->description('A short sentence showing it used naturally.'),
                ]))
                ->min(0)->max(self::MAX_WORDS),
            'phrases' => $schema->array()
                ->items($schema->object([
                    'phrase' => $sentence()->required()->description('A natural chunk of spoken English worth keeping.'),
                    'meaning' => $sentence()->required()->description('When a speaker reaches for it.'),
                    'example' => $sentence()->required()->description('A short sentence showing it in use.'),
                ]))
                ->min(0)->max(self::MAX_PHRASES),
            'grammar_notes' => $schema->array()
                ->items($schema->string()->max(600))
                ->min(0)->max(self::MAX_GRAMMAR_NOTES)
                ->description('Grammar points worth saving on their own, each a short note.'),
            'natural_version' => $schema->string()
                ->max(self::MAX_NATURAL_LENGTH)
                ->required()
                ->description('What a fluent speaker would have said for this turn, keeping the learner meaning.'),
        ];
    }

    /**
     * @param  array<string, mixed>  $autofill
     */
    private function isBlank(array $autofill): bool
    {
        if ($autofill['overall_feedback'] !== '' || $autofill['natural_version'] !== '') {
            return false;
        }

        foreach (['mistakes', 'vocabulary', 'phrases', 'grammar_notes'] as $box) {
            if ($autofill[$box] !== []) {
                return false;
            }
        }

        return true;
    }

    /**
     * @param  list<array{question: string, answer: string}>  $priorTurns
     */
    private function prompt(string $topic, string $question, string $answer, array $priorTurns): string
    {
        $prompt = 'Topic: '.trim($topic)."\n";

        if ($priorTurns !== []) {
            $earlier = '';
            foreach ($priorTurns as $turn) {
                $earlier .= '- Q: '.trim($turn['question'])."\n  A: ".trim($turn['answer'])."\n";
            }
            $prompt .= "\nEarlier turns of the same role-play, for context:\n".$earlier;
        }

        return $prompt."\nThe question asked just now:\n".trim($question)
            ."\n\nWhat the learner said in answer:\n".trim($answer)
            ."\n\nMark this turn.";
    }

    /**
     * The marking rules, kept beside the schema they describe.
     */
    private function boxRules(): string
    {
        return <<<'TEXT'

            Work only from what the learner actually said. If the answer is empty or unintelligible, return
            empty lists, an empty overall feedback and an empty natural version instead of inventing
            something to mark.

            overall_feedback: one or two plain sentences about the answer as a whole, naming one thing the
            learner did well and the main thing to improve next. Keep it encouraging and specific.
            mistakes: quote the learner's own wording in "original", give the fixed wording in "correction",
            and say why in "reason". Skip trivial slips that a native speaker would not notice; three real
            mistakes are worth more than ten small ones.
            vocabulary: pick words that were needed for this topic and that the learner avoided or misused.
            Each entry is one word, its meaning in this context, and a natural example sentence.
            phrases: give chunks of spoken English the learner could reuse in this situation, with when a
            speaker reaches for them and an example. Do not repeat anything already in vocabulary.
            grammar_notes: only a grammar point worth saving by itself, stated as a short instruction the
            learner can follow. Leave the list empty when the turn raises none.
            natural_version: rewrite the learner's own turn the way a fluent speaker would say it, keeping
            their meaning and their level of detail. Keep it a few sentences, as it will be read aloud.

            Write plain sentences with no markdown, no headings and no commentary about the exercise.
            TEXT;
    }
}
