<?php

declare(strict_types=1);

namespace App\Http\Requests\Auth;

use App\Http\Requests\Concerns\VerifiesTurnstile;
use App\Support\EmailPolicy;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;

/**
 * A recovery link's token and address, beside the new password and its
 * confirmation. The token itself is checked by the password broker, so an
 * already-used or expired link fails calmly after this request passes.
 */
class NewPasswordRequest extends FormRequest
{
    use VerifiesTurnstile;

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'token' => ['required', 'string'],
            'email' => ['required', 'string', EmailPolicy::lookup(), 'max:255'],
            'password' => ['required', 'string', 'confirmed', Password::defaults()],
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
