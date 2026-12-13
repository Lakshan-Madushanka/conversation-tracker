<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use App\Enums\AiProvider;
use App\Models\AiModel;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/**
 * A brand-new priced model. Rates are dollars per one million tokens, held
 * as decimal strings so a sub-cent price is never rounded away.
 */
final class StoreAiModelRequest extends FormRequest
{
    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'provider' => ['required', 'string', 'in:'.implode(',', AiProvider::values())],
            'model' => ['required', 'string', 'max:191'],
            'display_name' => ['nullable', 'string', 'max:191'],
            'input_rate' => ['required', 'numeric', 'min:0', 'max:9999'],
            'output_rate' => ['required', 'numeric', 'max:9999', 'min:0'],
            'cached_input_rate' => ['nullable', 'numeric', 'min:0', 'max:9999'],
        ];
    }

    /**
     * @return list<Closure(Validator):void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->hasAny(['provider', 'model'])) {
                    return;
                }

                $exists = AiModel::query()
                    ->where('provider', $this->string('provider')->toString())
                    ->where('model', $this->string('model')->trim()->toString())
                    ->exists();

                if ($exists) {
                    $validator->errors()->add(
                        'model',
                        'That model already has a price history. Insert a new rate for it instead.',
                    );
                }
            },
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'provider.in' => 'Choose one of the supported providers.',
            'input_rate.required' => 'A model without a price cannot be charged from.',
        ];
    }
}
