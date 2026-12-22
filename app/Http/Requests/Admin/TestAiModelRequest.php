<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use App\Enums\AiProvider;
use Illuminate\Foundation\Http\FormRequest;

/** A provider and model pair to test for live connectivity and response. */
final class TestAiModelRequest extends FormRequest
{
    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'provider' => ['required', 'string', 'in:'.implode(',', AiProvider::values())],
            'model' => ['required', 'string', 'max:191'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'provider.in' => 'Choose one of the supported providers.',
        ];
    }
}
