<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use App\Enums\AiProvider;
use Illuminate\Foundation\Http\FormRequest;

final class ApplyAiFeatureDefaultsRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'provider' => ['required', 'string', 'in:'.implode(',', AiProvider::values())],
            'model' => ['required', 'string', 'max:191'],
            'max_tokens' => ['required', 'integer', 'min:1', 'max:32768'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'provider.in' => 'Choose one of the supported providers.',
            'max_tokens.required' => 'Every AI call needs a token bound.',
        ];
    }
}
