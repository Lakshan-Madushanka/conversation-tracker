<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use App\Models\AiModel;
use App\Support\NumericString;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/**
 * A new rate row for an existing priced pair. Rates are never edited in
 * place, so an unchanged rate is refused rather than written as a row that
 * says nothing happened. This is also the admin review path for a change the
 * daily sync held back over the jump guard.
 */
final class InsertAiModelRateRequest extends FormRequest
{
    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'input_rate' => ['required', 'numeric', 'min:0', 'max:9999'],
            'output_rate' => ['required', 'numeric', 'min:0', 'max:9999'],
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
                if ($validator->errors()->hasAny(['input_rate', 'output_rate'])) {
                    return;
                }

                $row = AiModel::query()->find($this->route('model'));

                if (! $row instanceof AiModel) {
                    return;
                }

                $latest = AiModel::query()
                    ->where('provider', $row->provider)
                    ->where('model', $row->model)
                    ->orderByDesc('effective_from')
                    ->orderByDesc('id')
                    ->first();

                if ($latest instanceof AiModel
                    && bccomp(NumericString::of($latest->input_rate), NumericString::of((string) $this->input('input_rate')), 8) === 0
                    && bccomp(NumericString::of($latest->output_rate), NumericString::of((string) $this->input('output_rate')), 8) === 0) {
                    $validator->errors()->add(
                        'input_rate',
                        'Those rates match the current row, so there is nothing to insert.',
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
            'input_rate.required' => 'A rate row needs both prices.',
        ];
    }
}
