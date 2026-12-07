<?php

declare(strict_types=1);

namespace App\Http\Requests\Account;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Turning two-factor off. The password is checked here when the account has
 * one; the current authenticator or recovery code is checked by the action, so
 * a request against an account with two-factor off still reaches its 404.
 */
class DisableTwoFactorRequest extends FormRequest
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
