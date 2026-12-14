<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * What the topic-suggestion popup sends: an optional description of what the
 * learner wants to practise.
 *
 * The number of topics is never the learner's to choose — it sets the size of a
 * paid call and belongs to the admin settings.
 */
final class SuggestTopicsRequest extends FormRequest
{
    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'description' => ['nullable', 'string', 'max:600'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'description.max' => 'Tell the AI a little about what you want to practise, up to 600 characters.',
        ];
    }

    public function description(): ?string
    {
        $description = $this->validated('description');

        return is_string($description) && trim($description) !== '' ? $description : null;
    }
}
