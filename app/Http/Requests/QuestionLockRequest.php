<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Names the question whose AI-filled fields are being locked or released.
 *
 * The session comes from the address, which is already limited to the signed-in
 * learner's rows; the id alone is never trusted to belong to it.
 */
final class QuestionLockRequest extends FormRequest
{
    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'question_id' => ['required', 'integer', 'min:1'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'question_id.required' => 'Say which question this is about.',
        ];
    }

    public function questionId(): int
    {
        return (int) $this->validated('question_id');
    }
}
