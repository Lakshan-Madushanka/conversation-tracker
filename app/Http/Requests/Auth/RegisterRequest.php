<?php

declare(strict_types=1);

namespace App\Http\Requests\Auth;

use App\Http\Requests\Concerns\VerifiesTurnstile;
use App\Support\EmailPolicy;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;

/**
 * A new account: name, a unique address and a confirmed password that meets
 * the configured policy. The Turnstile token is checked here too, so the
 * controller only receives values that already passed.
 */
class RegisterRequest extends FormRequest
{
    use VerifiesTurnstile;

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', EmailPolicy::owned(), 'max:255'],
            'password' => ['required', 'string', 'confirmed', Password::defaults()],
            ...$this->turnstileRules(),
        ];
    }

    /** Addresses are compared in one case, so the same learner cannot register twice. */
    protected function prepareForValidation(): void
    {
        $email = $this->input('email');

        if (is_string($email)) {
            $this->merge(['email' => Str::lower($email)]);
        }
    }
}
