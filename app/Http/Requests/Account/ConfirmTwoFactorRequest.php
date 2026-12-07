<?php

declare(strict_types=1);

namespace App\Http\Requests\Account;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * The six-digit code that confirms a pending setup.
 */
class ConfirmTwoFactorRequest extends FormRequest
{
    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        $pending = $this->user()?->hasPendingTwoFactorSetup() === true;

        return [
            'code' => [
                Rule::when($pending, ['required', 'digits:6']),
            ],
        ];
    }
}
