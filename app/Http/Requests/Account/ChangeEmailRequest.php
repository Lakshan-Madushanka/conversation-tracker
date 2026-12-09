<?php

declare(strict_types=1);

namespace App\Http\Requests\Account;

use App\Support\EmailPolicy;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;

/**
 * A requested new address, with the current password proving the learner
 * asked for it.
 *
 * Whether the address is already the current one, or is held by another
 * account, is decided by the action: it has to inspect both the active and
 * the pending address of every account.
 */
class ChangeEmailRequest extends FormRequest
{
    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'email' => ['required', 'string', EmailPolicy::owned(), 'max:255'],
            'password' => ['required', 'string', 'current_password'],
        ];
    }

    protected function prepareForValidation(): void
    {
        $email = $this->input('email');

        if (is_string($email)) {
            $this->merge(['email' => Str::lower(trim($email))]);
        }
    }
}
