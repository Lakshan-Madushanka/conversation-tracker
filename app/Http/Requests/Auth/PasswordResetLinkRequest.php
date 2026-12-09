<?php

declare(strict_types=1);

namespace App\Http\Requests\Auth;

use App\Http\Requests\Concerns\VerifiesTurnstile;
use App\Support\EmailPolicy;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;

/**
 * The address to send a recovery link to. Whether that address belongs to an
 * account is never part of the answer.
 */
class PasswordResetLinkRequest extends FormRequest
{
    use VerifiesTurnstile;

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'email' => ['required', 'string', EmailPolicy::lookup(), 'max:255'],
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
