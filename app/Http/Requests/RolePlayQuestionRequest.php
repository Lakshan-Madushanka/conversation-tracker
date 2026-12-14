<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * The turn request for AI role-play: the topic the learner chose and the
 * questions this session has already asked.
 *
 * The earlier questions travel so the next one moves the scene along instead of
 * repeating an opener. Only the recent turns matter to that, and each is capped
 * at the length the editor itself allows, so a hand-made request cannot turn one
 * paid call into a transcript dump.
 */
final class RolePlayQuestionRequest extends FormRequest
{
    /** How many earlier turns the provider is shown. */
    private const int MAX_ASKED = 12;

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'topic' => ['required', 'string', 'max:120'],
            'asked' => ['nullable', 'array', 'max:'.self::MAX_ASKED],
            'asked.*' => ['required', 'string', 'max:320'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'topic.required' => 'Fill in the topic before starting a role-play.',
            'topic.max' => 'Please keep the topic short — up to 120 characters.',
            'asked.max' => 'Only the recent turns are needed to keep the role-play moving.',
        ];
    }

    public function topic(): string
    {
        return trim((string) $this->validated('topic'));
    }

    /**
     * The questions asked so far, newest last.
     *
     * @return list<string>
     */
    public function asked(): array
    {
        $asked = $this->validated('asked') ?? [];
        if (! is_array($asked)) {
            return [];
        }

        return array_values(array_filter(
            array_map(strval(...), $asked),
            fn (string $question): bool => trim($question) !== '',
        ));
    }
}
