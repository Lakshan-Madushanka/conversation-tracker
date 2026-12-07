<?php

declare(strict_types=1);

namespace App\Http\Requests\Auth;

use Illuminate\Foundation\Http\FormRequest;

/**
 * A second-factor answer. Exactly one field is expected, but both are accepted
 * so the screen can switch between an authenticator code and a recovery code
 * without the request guessing which one was meant.
 */
class TwoFactorChallengeRequest extends FormRequest
{
    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'code' => ['nullable', 'digits:6'],
            'recovery_code' => ['nullable', 'string', 'max:64'],
        ];
    }

    /**
     * @return list<callable>
     */
    public function after(): array
    {
        return [
            function ($validator): void {
                if (blank($this->input('code')) && blank($this->input('recovery_code'))) {
                    $validator->errors()->add(
                        'code',
                        'Enter the code from your authenticator app or a recovery code.',
                    );
                }
            },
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
