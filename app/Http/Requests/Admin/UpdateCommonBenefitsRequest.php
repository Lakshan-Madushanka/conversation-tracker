<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

/**
 * The shared benefits block, as an ordered list.
 */
final class UpdateCommonBenefitsRequest extends FormRequest
{
    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'features' => ['required', 'array', 'between:1,30'],
            'features.*' => ['required', 'string', 'min:2', 'max:200'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'features.required' => 'Keep at least one shared benefit on the list.',
        ];
    }

    /**
     * The benefits in the order the admin arranged them.
     *
     * @return list<string>
     */
    public function benefitBodies(): array
    {
        /** @var list<string> $features */
        $features = array_values(array_map(strval(...), (array) $this->validated('features')));

        return $features;
    }
}
