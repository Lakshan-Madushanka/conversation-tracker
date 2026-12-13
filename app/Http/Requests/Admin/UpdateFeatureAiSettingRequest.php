<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use App\Enums\AiProvider;
use Illuminate\Foundation\Http\FormRequest;

/**
 * The bounds for pointing one AI feature at a priced model. Whether the pair
 * actually has an active price is the action's check, since that is a state
 * of the rate history rather than a shape of the input.
 */
final class UpdateFeatureAiSettingRequest extends FormRequest
{
    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'provider' => ['required', 'string', 'in:'.implode(',', AiProvider::values())],
            'model' => ['required', 'string', 'max:191'],
            'max_tokens' => ['required', 'integer', 'min:1', 'max:32768'],
            'temperature' => ['nullable', 'numeric', 'between:0,2'],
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
