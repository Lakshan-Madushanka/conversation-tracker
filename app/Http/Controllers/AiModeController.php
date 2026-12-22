<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\Ai\AutofillQuestionFeedback;
use App\Actions\Ai\GenerateRolePlayQuestion;
use App\Actions\Ai\LockAiFilledQuestion;
use App\Actions\Ai\SuggestTopics;
use App\Actions\Ai\UnlockAiFilledQuestion;
use App\Exceptions\AiAccessExpiredException;
use App\Exceptions\AiAnswerUnusableException;
use App\Exceptions\AiCreditsExhaustedException;
use App\Http\Requests\AutofillQuestionFeedbackRequest;
use App\Http\Requests\QuestionLockRequest;
use App\Http\Requests\RolePlayQuestionRequest;
use App\Http\Requests\SuggestTopicsRequest;
use App\Http\Resources\AiCallResource;
use App\Models\PracticeQuestion;
use App\Models\PracticeSession;
use App\Models\User;
use App\Queries\CreditBalance;
use Exception;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/**
 * AI Mode: topic suggestion, role-play turns, and the feedback that fills a
 * answered question.
 *
 * Every route here is Premium and metered, and each answer is written by the
 * gateway that charges for it. No payload carries audio: a spoken answer is
 * transcribed in the browser and only its words are sent.
 *
 * A refusal is a small JSON contract rather than an exception page, so the editor
 * can say what happened and point at the next step. A provider's own error text
 * never reaches the learner, and a call that failed before answering is never
 * charged.
 */
class AiModeController extends Controller
{
    public function __construct(private readonly CreditBalance $balance) {}

    /**
     * The topics behind the suggestion popup.
     */
    public function topics(
        SuggestTopicsRequest $request,
        SuggestTopics $suggestTopics,
    ): JsonResponse {
        /** @var User $learner */
        $learner = $request->user();

        return $this->paid(
            $request,
            $learner,
            fn (): array => $suggestTopics->handle($learner, $request->description()),
        );
    }

    /**
     * The next role-play question for the topic the learner is working on.
     */
    public function question(
        RolePlayQuestionRequest $request,
        GenerateRolePlayQuestion $generateRolePlayQuestion,
    ): JsonResponse {
        /** @var User $learner */
        $learner = $request->user();

        return $this->paid(
            $request,
            $learner,
            fn (): array => $generateRolePlayQuestion->handle($learner, $request->topic(), $request->asked()),
        );
    }

    /**
     * The feedback for one answered question, as the editor's overall remark
     * and five boxes.
     */
    public function autofill(
        AutofillQuestionFeedbackRequest $request,
        AutofillQuestionFeedback $autofillQuestionFeedback,
    ): JsonResponse {
        /** @var User $learner */
        $learner = $request->user();

        return $this->paid(
            $request,
            $learner,
            fn (): array => $autofillQuestionFeedback->handle(
                user: $learner,
                topic: $request->topic(),
                question: $request->question(),
                answer: $request->answer(),
                priorTurns: $request->turns(),
            ),
        );
    }

    /**
     * Records that the AI wrote a question's fields, so the editor keeps them
     * locked across a reload until the learner unlocks them on purpose.
     */
    public function lock(
        PracticeSession $session,
        QuestionLockRequest $request,
        LockAiFilledQuestion $lockAiFilledQuestion,
    ): JsonResponse {
        $question = $this->questionOf($session, $request->questionId());

        if (! $question instanceof PracticeQuestion) {
            return $this->missingQuestion();
        }

        if (! $question->aiFieldsLocked()) {
            $lockAiFilledQuestion->handle($question);
        }

        return $this->lockState($question);
    }

    /**
     * Releases the lock after the editor has warned what that lets be changed.
     */
    public function unlock(
        PracticeSession $session,
        QuestionLockRequest $request,
        UnlockAiFilledQuestion $unlockAiFilledQuestion,
    ): JsonResponse {
        $question = $this->questionOf($session, $request->questionId());

        if (! $question instanceof PracticeQuestion) {
            return $this->missingQuestion();
        }

        if ($question->aiFieldsLocked()) {
            $unlockAiFilledQuestion->handle($question);
        }

        return $this->lockState($question);
    }

    /**
     * The question being locked, and only ever one that belongs to this learner:
     * the session in the address is already limited to their rows, and the
     * question must hang off that session.
     */
    private function questionOf(PracticeSession $session, int $questionId): ?PracticeQuestion
    {
        return $session->questions()->whereKey($questionId)->first();
    }

    /**
     * A question that is not part of this session. The same answer for someone
     * else's id and for one that never existed, so no probe learns which.
     */
    private function missingQuestion(): JsonResponse
    {
        return response()->json([
            'reason' => 'not_found',
            'message' => 'That question is not part of this session.',
        ], 404);
    }

    private function lockState(PracticeQuestion $question): JsonResponse
    {
        return response()->json([
            'locked' => $question->aiFieldsLocked(),
            'ai_filled_at' => $question->ai_filled_at?->toIso8601String(),
        ]);
    }

    /**
     * Run a metered call and answer with its payload and the balance after it.
     *
     * @param  callable(): array{credits_used: string, ...}  $call
     */
    private function paid(Request $request, User $learner, callable $call): JsonResponse
    {
        try {
            $answer = $call();
        } catch (Exception $exception) {
            return $this->refusal($exception);
        }

        return response()->json(
            (new AiCallResource($answer, $this->balance->displayed($learner)))->toArray($request),
        );
    }

    /**
     * The calm form of a refusal: what happened, what to do next, and none of the
     * provider's own words.
     */
    private function refusal(Exception $exception): JsonResponse
    {
        if ($exception instanceof AiAccessExpiredException) {
            return response()->json([
                'reason' => 'premium_required',
                'message' => $exception->getMessage(),
                'plans_url' => route('plans.index'),
            ], 403);
        }

        if ($exception instanceof AiCreditsExhaustedException) {
            return response()->json([
                'reason' => 'credits_exhausted',
                'message' => $exception->getMessage(),
                'plans_url' => route('plans.index'),
            ], 402);
        }

        if ($exception instanceof AiAnswerUnusableException) {
            return response()->json([
                'reason' => 'unusable_answer',
                'message' => $exception->getMessage(),
            ], 503);
        }

        // A provider that failed, or a model an admin has not priced: worth a log
        // line, and nothing beyond a sentence for the learner.
        Log::notice('AI Mode call refused', ['error' => $exception->getMessage()]);

        return response()->json([
            'reason' => 'unavailable',
            'message' => 'AI Mode is not answering right now. Please try again in a moment.',
        ], 503);
    }
}
