<?php

declare(strict_types=1);

namespace App\Actions\Ai;

use App\Enums\AiFeature;
use App\Exceptions\AiAnswerUnusableException;
use App\Models\User;
use App\Support\AiAnswers;
use App\Support\AiGateway;
use Illuminate\Contracts\JsonSchema\JsonSchema;

/**
 * The next role-play question for a session the learner is in.
 *
 * The AI plays the other person in the scenario and asks one turn at a time. The
 * questions already asked travel with the call so the thread moves forward
 * instead of circling back to the same opener, which is the one thing that
 * makes a role-play feel broken. Nothing is written here: the question lands in
 * the editor and the normal save path stores it.
 */
final readonly class GenerateRolePlayQuestion
{
    /** One spoken turn, not a paragraph. */
    private const int MAX_QUESTION_LENGTH = 320;

    private const int MAX_ROLE_LENGTH = 120;

    /** How much of the thread the provider is shown before the new turn. */
    private const int PRIOR_TURNS = 12;

    private const string INSTRUCTIONS = <<<'TEXT'
        You are the other person in an English learner's spoken role-play. The learner is practising
        speaking by answering you out loud, one turn at a time.

        Stay in the scene named by the topic. Ask exactly one short question per reply, the way a real
        person would ask it in that situation: natural spoken English, one or two sentences, no stage
        directions, no greetings repeated, no listing of options.

        Move the conversation forward from the turns already exchanged and never repeat a question that
        has been asked. Keep the language a learner can answer: common words, straightforward structure,
        and nothing that needs specialist knowledge to reply to.

        Name the role you are playing in the scene in a few words, such as "a hotel receptionist".
        TEXT;

    public function __construct(private AiGateway $gateway) {}

    /**
     * @param  list<string>  $askedQuestions
     * @return array{role: string, question: string, credits_used: string}
     */
    public function handle(User $user, string $topic, array $askedQuestions = []): array
    {
        $result = $this->gateway->generateStructured(
            user: $user,
            feature: AiFeature::RolePlayQuestion,
            instructions: self::INSTRUCTIONS,
            prompt: $this->prompt($topic, $askedQuestions),
            schema: fn (JsonSchema $schema): array => [
                'role' => $schema
                    ->string()
                    ->max(self::MAX_ROLE_LENGTH)
                    ->required()
                    ->description('Who you are in the scene, in a few words.'),
                'question' => $schema
                    ->string()
                    ->max(self::MAX_QUESTION_LENGTH)
                    ->required()
                    ->description('The one question you ask next, as spoken English.'),
            ],
        );

        $question = AiAnswers::text($result->data['question'] ?? null, self::MAX_QUESTION_LENGTH);

        if ($question === '') {
            throw new AiAnswerUnusableException;
        }

        return [
            'role' => AiAnswers::text($result->data['role'] ?? null, self::MAX_ROLE_LENGTH),
            'question' => $question,
            'credits_used' => $result->creditsUsed,
        ];
    }

    /**
     * @param  list<string>  $askedQuestions
     */
    private function prompt(string $topic, array $askedQuestions): string
    {
        $prompt = 'Topic: '.trim($topic);

        $asked = array_slice(
            array_values(array_filter($askedQuestions, fn (string $q): bool => trim($q) !== '')),
            -self::PRIOR_TURNS,
        );

        if ($asked === []) {
            return $prompt."\n\nNo turns have been exchanged yet. Open the scene.";
        }

        $listing = '';
        foreach ($asked as $index => $question) {
            $listing .= ($index + 1).'. '.trim($question)."\n";
        }

        return $prompt."\n\nQuestions already asked, which must not be repeated:\n".$listing
            ."\nAsk the next question in this conversation.";
    }
}
