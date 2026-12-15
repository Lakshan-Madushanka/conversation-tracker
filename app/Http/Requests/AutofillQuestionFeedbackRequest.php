<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * One turn of a role-play sent for marking: the topic, the question, what the
 * learner said, and the earlier turns as context.
 *
 * Text only, always. Speech is transcribed in the browser, so no request in this
 * feature carries audio and nothing here accepts a file. The bounds exist because
 * the payload becomes the input side of a billed call.
 */
final class AutofillQuestionFeedbackRequest extends FormRequest
{
    private const int MAX_TURNS = 12;

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'topic' => ['required', 'string', 'max:120'],
            'question' => ['required', 'string', 'max:2000'],
            'answer' => ['required', 'string', 'max:8000'],
            'turns' => ['nullable', 'array', 'max:'.self::MAX_TURNS],
            'turns.*.question' => ['required', 'string', 'max:2000'],
            'turns.*.answer' => ['required', 'string', 'max:8000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'question.required' => 'There is nothing to mark without a question.',
            'answer.required' => 'Write or say your answer before the AI marks it.',
            'turns.max' => 'Only the recent turns are needed as context.',
        ];
    }

    public function topic(): string
    {
        return trim((string) $this->validated('topic'));
    }

    public function question(): string
    {
        return trim((string) $this->validated('question'));
    }

    public function answer(): string
    {
        return trim((string) $this->validated('answer'));
    }

    /**
     * The turns before this one, oldest first.
     *
     * @return list<array{question: string, answer: string}>
     */
    public function turns(): array
    {
        $turns = $this->validated('turns');
        if (! is_array($turns)) {
            return [];
        }

        $context = [];
        foreach ($turns as $turn) {
            if (! is_array($turn)) {
                continue;
            }

            $context[] = [
                'question' => trim((string) ($turn['question'] ?? '')),
                'answer' => trim((string) ($turn['answer'] ?? '')),
            ];
        }

        return $context;
    }
}
