<?php

declare(strict_types=1);

namespace App\Http\Requests\Account;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Replacing the recovery codes. A password account confirms its password; a
 * social-only account proves itself with a current authenticator or recovery
 * code instead, checked by the controller.
 */
class RegenerateRecoveryCodesRequest extends FormRequest
{
    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        $user = $this->user();

        $needsPassword = $user !== null
            && $user->hasPassword()
            && $user->hasTwoFactorEnabled();

        return [
            'current_password' => [
                Rule::when($needsPassword, ['required', 'string', 'current_password']),
            ],
            'code' => ['nullable', 'digits:6'],
            'recovery_code' => ['nullable', 'string', 'max:64'],
        ];
    }

    protected function prepareForValidation(): void
    {
        $recovery = $this->input('recovery_code');

        if (is_string($recovery)) {
            $this->merge(['recovery_code' => trim($recovery)]);
        }
    }
}
