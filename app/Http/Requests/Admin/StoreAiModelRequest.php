<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use App\Enums\AiProvider;
use App\Models\AiModel;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/** A new model selected from a configured provider's text model catalog. */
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
        ];
    }
}
