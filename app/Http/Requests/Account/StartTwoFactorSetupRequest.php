<?php

declare(strict_types=1);

namespace App\Http\Requests\Account;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Starting two-factor setup. An account with a password confirms it first; a
 * social-only account has none to confirm, and the signed-in session plus the
 * code still to come are the proof.
 */
class StartTwoFactorSetupRequest extends FormRequest
{
    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        $user = $this->user();

        $needsPassword = $user !== null
            && $user->hasPassword()
            && ! $user->hasTwoFactorEnabled();

        return [
            'current_password' => [
                Rule::when($needsPassword, ['required', 'string', 'current_password']),
            ],
        ];
    }
}
