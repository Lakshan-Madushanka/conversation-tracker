<?php

declare(strict_types=1);

namespace App\Http\Requests\Account;

use App\Support\AccountDeletionRules;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * The current password plus the exact confirmation word. Both must be right
 * before the account is locked.
 */
class DeleteAccountRequest extends FormRequest
{
    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'password' => ['required', 'string', 'current_password'],
            'confirm' => [
                'required',
                'string',
                Rule::in([AccountDeletionRules::CONFIRMATION_WORD]),
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'confirm.in' => 'Type DELETE to confirm.',
        ];
    }
}
