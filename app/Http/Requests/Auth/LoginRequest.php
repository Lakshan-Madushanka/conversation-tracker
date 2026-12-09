<?php

declare(strict_types=1);

namespace App\Http\Requests\Auth;

use App\Http\Requests\Concerns\VerifiesTurnstile;
use App\Support\EmailPolicy;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;

/**
 * Email and password for sign-in, with the optional "Remember me" choice and
 * the Turnstile token when the challenge is configured.
 */
class LoginRequest extends FormRequest
{
    use VerifiesTurnstile;

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'email' => ['required', 'string', EmailPolicy::lookup(), 'max:255'],
            'password' => ['required', 'string'],
            'remember' => ['boolean'],
            ...$this->turnstileRules(),
        ];
    }

    protected function prepareForValidation(): void
    {
        $email = $this->input('email');

        if (is_string($email)) {
            $this->merge(['email' => Str::lower($email)]);
        }
    }
}
